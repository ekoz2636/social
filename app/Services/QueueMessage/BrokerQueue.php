<?php

declare(strict_types=1);

namespace App\Services\QueueMessage;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Queue;
use PhpAmqpLib\Channel\AMQPChannel;
use VladimirYuldashev\LaravelQueueRabbitMQ\Queue\RabbitMQQueue;

/**
 * Must be a singleton.
 */
class BrokerQueue
{
    /**
     * Turned on once per channel: a second time the client counts messages from one again, the broker does not.
     */
    private ?AMQPChannel $confirmedChannel = null;

    private ?string $rejection = null;

    public function push(ShouldQueue $job, string $queue): void
    {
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
        // a live channel must stay: the worker acknowledges its job there
        if (!$channel->is_open() || !$connection->getConnection()->isConnected()) {
            $channel = $connection->getChannel(true);
        }

        if ($channel === $this->confirmedChannel) {
            return $channel;
        }

        // without them a rejection looks like a success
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
