<?php

declare(strict_types=1);

namespace Tests\Unit\Services\QueueMessage;

use App\Jobs\MessagesDeleteFromIndex;
use App\Services\QueueMessage\BrokerQueue;
use Illuminate\Contracts\Queue\Queue as QueueContract;
use Illuminate\Queue\Connectors\ConnectorInterface;
use Illuminate\Queue\Events\WorkerStopping;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Queue\WorkerStopReason;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AbstractConnection;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use Tests\TestCase;
use VladimirYuldashev\LaravelQueueRabbitMQ\Queue\Connection\ConfigFactory;
use VladimirYuldashev\LaravelQueueRabbitMQ\Queue\QueueConfig;
use VladimirYuldashev\LaravelQueueRabbitMQ\Queue\RabbitMQQueue;

/**
 * The only test with mocks: there is no RabbitMQ in CI, and a refusal of the broker cannot be caused on purpose.
 * Only the classes of the driver are replaced.
 */
class BrokerQueueTest extends TestCase
{
    private const string QUEUE = 'messagesDeleteFromIndex';

    /** @var list<string> calls to the driver in the order they were made */
    private array $calls = [];

    public function testConfirmModeIsTurnedOnOncePerChannel(): void
    {
        $channel = $this->channel();
        $channel->expects($this->once())->method('confirm_select');
        $this->useDriver($channel);
        $brokerQueue = new BrokerQueue();

        $brokerQueue->push($this->job(), self::QUEUE);
        $brokerQueue->push($this->job(), self::QUEUE);

        $this->assertSame(['confirm', 'push ' . self::QUEUE, 'wait 3', 'push ' . self::QUEUE, 'wait 3'], $this->calls);
    }

    public function testServiceIsSharedSoTheChannelIsRemembered(): void
    {
        $this->assertSame($this->app->make(BrokerQueue::class), $this->app->make(BrokerQueue::class));
    }

    public function testRefusedMessage(): void
    {
        $channel = $this->channel(nacks: [true, false]);
        $channel->expects($this->once())->method('confirm_select');
        $this->useDriver($channel);
        $brokerQueue = new BrokerQueue();

        $this->assertRejected($brokerQueue, 'the broker refused it');

        // the refusal belongs to that message only
        $brokerQueue->push($this->job(), self::QUEUE);
        $this->assertSame('wait 3', \end($this->calls));
    }

    public function testMessageReturnedFromMissingQueue(): void
    {
        $channel = $this->channel(returns: [true, false]);
        $channel->expects($this->once())->method('confirm_select');
        $this->useDriver($channel);
        $brokerQueue = new BrokerQueue();

        $this->assertRejected($brokerQueue, '312 NO_ROUTE');

        $brokerQueue->push($this->job(), self::QUEUE);
        $this->assertSame('wait 3', \end($this->calls));
    }

    public function testConfirmationTimeoutIsNotSuccess(): void
    {
        $channel = $this->createStub(AMQPChannel::class);
        $channel->method('is_open')->willReturn(true);
        $channel->method('wait_for_pending_acks_returns')->willThrowException(new AMQPTimeoutException('Timeout'));
        $this->useDriver($channel);

        $this->expectException(AMQPTimeoutException::class);
        new BrokerQueue()->push($this->job(), self::QUEUE);
    }

    #[DataProvider('deadChannels')]
    public function testDeadChannelIsReplaced(bool $isOpen, bool $isConnected): void
    {
        $dead = $this->channel(isOpen: $isOpen);
        $dead->expects($this->never())->method('confirm_select');
        $new = $this->channel();
        $new->expects($this->once())->method('confirm_select');
        $this->useDriver($dead, $new, $isConnected);
        $brokerQueue = new BrokerQueue();

        $brokerQueue->push($this->job(), self::QUEUE);
        $brokerQueue->push($this->job(), self::QUEUE);

        $this->assertSame(
            ['new channel', 'confirm', 'push ' . self::QUEUE, 'wait 3', 'push ' . self::QUEUE, 'wait 3'],
            $this->calls
        );
    }

    /**
     * @return array<string, array{bool, bool}>
     */
    public static function deadChannels(): array
    {
        return [
            'channel is closed' => [false, true],
            'connection is lost' => [true, false],
        ];
    }

    /**
     * A late reply would be taken for the reply to the next request, so the worker must not go on with the same channel.
     */
    public function testWorkerStopsAfterTimeout(): void
    {
        $channel = $this->createMock(AMQPChannel::class);
        $channel->expects($this->once())->method('basic_get')->willThrowException(new AMQPTimeoutException('Timeout'));
        $connection = $this->createStub(AbstractConnection::class);
        $connection->method('channel')->willReturn($channel);
        $this->useQueue(new RabbitMQQueue(new QueueConfig())->setConnection($connection));

        $reason = null;
        Event::listen(WorkerStopping::class, static function (WorkerStopping $event) use (&$reason): void {
            $reason = $event->reason;
        });

        // stopWhenEmpty only keeps the test from running forever if the timeout is ignored
        $status = $this->app->make('queue.worker')->daemon('stub', self::QUEUE, new WorkerOptions(sleep: 0, stopWhenEmpty: true));

        $this->assertSame(WorkerStopReason::LostConnection, $reason);
        $this->assertSame(0, $status);
    }

    /**
     * Without the timeout a hung broker would block the request; with one above the read timeout the driver does not connect.
     */
    public function testReplyOfTheBrokerIsNotAwaitedForever(): void
    {
        $config = ConfigFactory::make(config()->array('queue.connections.rabbitmq'));

        $this->assertGreaterThan(0, $config->getChannelRPCTimeout());
        $this->assertLessThanOrEqual(\min($config->getReadTimeout(), $config->getWriteTimeout()), $config->getChannelRPCTimeout());
    }

    private function assertRejected(BrokerQueue $brokerQueue, string $reason): void
    {
        try {
            $brokerQueue->push($this->job(), self::QUEUE);
        } catch (\RuntimeException $exception) {
            $this->assertSame('Message has not been accepted to the queue ' . self::QUEUE . ": {$reason}", $exception->getMessage());

            return;
        }

        $this->fail('The message has been considered accepted.');
    }

    private function job(): MessagesDeleteFromIndex
    {
        return new MessagesDeleteFromIndex([1]);
    }

    /**
     * @param list<bool> $nacks   whether the broker refuses the first, second and following messages
     * @param list<bool> $returns the same for messages that no queue has received
     */
    private function channel(bool $isOpen = true, array $nacks = [], array $returns = []): AMQPChannel & MockObject
    {
        $nackHandler = null;
        $returnListener = null;

        $channel = $this->getMockBuilder(AMQPChannel::class)->disableOriginalConstructor()->getMock();
        $channel->method('is_open')->willReturn($isOpen);
        $channel->method('set_nack_handler')->willReturnCallback(static function (callable $handler) use (&$nackHandler): void {
            $nackHandler = $handler;
        });
        $channel->method('set_return_listener')->willReturnCallback(static function (callable $listener) use (&$returnListener): void {
            $returnListener = $listener;
        });
        $channel->method('confirm_select')->willReturnCallback(function (): void {
            $this->calls[] = 'confirm';
        });
        $channel->method('wait_for_pending_acks_returns')->willReturnCallback(
            function (float $timeout) use (&$nackHandler, &$returnListener, &$nacks, &$returns): void {
                $this->calls[] = "wait {$timeout}";
                if (\array_shift($nacks) === true && \is_callable($nackHandler)) {
                    $nackHandler();
                }
                if (\array_shift($returns) === true && \is_callable($returnListener)) {
                    $returnListener(312, 'NO_ROUTE');
                }
            }
        );

        return $channel;
    }

    /**
     * @param AMQPChannel|null $newChannel what the driver opens instead of the first channel; null if it must not be asked to
     */
    private function useDriver(AMQPChannel $channel, ?AMQPChannel $newChannel = null, bool $isConnected = true): void
    {
        $connection = $this->createStub(AbstractConnection::class);
        $connection->method('isConnected')->willReturnCallback(static function () use (&$isConnected): bool {
            return $isConnected;
        });

        $queue = $this->createStub(RabbitMQQueue::class);
        $queue->method('setConnectionName')->willReturnSelf();
        $queue->method('getConnection')->willReturn($connection);
        $queue->method('getChannel')->willReturnCallback(
            function (bool $forceNew = false) use (&$channel, $newChannel, &$isConnected): AMQPChannel {
                if ($forceNew) {
                    $this->assertNotNull($newChannel, 'A live channel must not be replaced: a worker acknowledges its job there.');
                    $this->calls[] = 'new channel';
                    $channel = $newChannel;
                    $isConnected = true;
                }

                return $channel;
            }
        );
        $queue->method('push')->willReturnCallback(function (object $job, mixed $data, string $name): void {
            $this->calls[] = "push {$name}";
        });
        $this->useQueue($queue);
    }

    private function useQueue(QueueContract $queue): void
    {
        Queue::addConnector('stub', static fn(): ConnectorInterface => new class ($queue) implements ConnectorInterface {
            public function __construct(private readonly QueueContract $queue) {}

            /**
             * @param array<mixed> $config
             */
            public function connect(array $config): QueueContract
            {
                return $this->queue;
            }
        });
        config(['queue.default' => 'stub', 'queue.connections.stub' => ['driver' => 'stub']]);
    }
}
