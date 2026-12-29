<?php

declare(strict_types=1);

namespace App\Services\QueueMessage;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Queue;
use PhpAmqpLib\Channel\AMQPChannel;
use VladimirYuldashev\LaravelQueueRabbitMQ\Queue\RabbitMQQueue;

/**
 * Pushes jobs to the queue and makes sure that RabbitMQ has accepted them. Must be a singleton.
 */
class BrokerQueue
{
    /**
     * The confirm mode must be turned on once per channel: the second time the client starts to count messages
     * from one, the broker does not, and the confirmations no longer match.
     */
    private ?AMQPChannel $confirmedChannel = null;

    private ?string $rejection = null;

    /**
     * An exception means that the message has not been accepted.
     */
    public function push(ShouldQueue $job, string $queue): void
    {
        // the connection is not kept: Queue::fake() replaces it in tests
        $connection = Queue::connection();
        if (!$connection instanceof RabbitMQQueue) {
            $connection->push($job, '', $queue);

            return;
        }

        $channel = $this->getConfirmedChannel($connection);
        $this->rejection = null;
        $connection->push($job, '', $queue);
        $channel->wait_for_pending_acks_returns(config()->float('queue.messages.confirm_timeout'));

        $this->assertAccepted($queue);
    }

    private function getConfirmedChannel(RabbitMQQueue $connection): AMQPChannel
    {
        $channel = $connection->getChannel();
        // the driver returns a closed channel as it is; a live one must not be replaced, a worker acknowledges its job there
        if (!$channel->is_open() || !$connection->getConnection()->isConnected()) {
            $channel = $connection->getChannel(true);
        }

        if ($channel === $this->confirmedChannel) {
            return $channel;
        }

        // without the handlers both cases look like a success
        $channel->set_nack_handler(function (): void {
            $this->rejection = 'the broker refused it';
        });
        $channel->set_return_listener(function (int $code, string $reason): void {
            $this->rejection = "{$code} {$reason}";
        });
        $channel->confirm_select();
        $this->confirmedChannel = $channel;

        return $channel;
    }

    private function assertAccepted(string $queue): void
    {
        if ($this->rejection !== null) {
            throw new \RuntimeException("Message has not been accepted to the queue {$queue}: {$this->rejection}");
        }
    }
}
