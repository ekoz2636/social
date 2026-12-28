<?php

declare(strict_types=1);

namespace App\Services\QueueMessage;

use App\Models\QueueMessage;
use App\Repositories\QueueMessage\QueueMessageRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Exception\AMQPExceptionInterface;
use PhpAmqpLib\Exception\AMQPProtocolChannelException;

class PublishService
{
    private const int MAX_ERROR_LENGTH = 1000;

    public function __construct(
        private readonly QueueMessageRepositoryInterface $queueMessageRepository,
        private readonly BrokerQueue $brokerQueue,
    ) {}

    /**
     * @param int[] $ids
     */
    public function publish(array $ids): void
    {
        $lease = config()->integer('queue.messages.lease');

        foreach ($ids as $id) {
            $queueMessage = $this->queueMessageRepository->claim($id, $lease);
            if ($queueMessage === null) {
                continue;
            }

            // the only try/catch of the application: the data is already committed, so a failure
            // of the broker must not reach the client and must not stop the other messages
            try {
                $this->brokerQueue->push($this->restoreJob($queueMessage), $queueMessage->queue);
            } catch (\Throwable $exception) {
                $this->registerFailure($queueMessage, $exception);
                // nobody has tried to send the rest, so they do not lose an attempt
                if ($this->isBrokerUnavailable($exception)) {
                    return;
                }

                continue;
            }

            $this->queueMessageRepository->markSuccess($queueMessage);
        }
    }

    /**
     * Finishes messages whose last attempt was interrupted: nothing else would take them.
     */
    public function failExhausted(): void
    {
        foreach ($this->queueMessageRepository->getExhausted(config()->integer('queue.messages.max_attempts')) as $queueMessage) {
            $this->fail($queueMessage, 'The last attempt was interrupted');
        }
    }

    private function restoreJob(QueueMessage $queueMessage): ShouldQueue
    {
        $body = \base64_decode($queueMessage->body, true);
        $job = $body === false ? null : \unserialize($body);
        // the class of the job may have been renamed or deleted since the message was written
        if (!$job instanceof ShouldQueue) {
            throw new \RuntimeException('Body of the message is not a job');
        }

        return $job;
    }

    private function registerFailure(QueueMessage $queueMessage, \Throwable $exception): void
    {
        $error = $this->getErrorText($exception);
        if ($queueMessage->attempts >= config()->integer('queue.messages.max_attempts')) {
            $this->fail($queueMessage, $error);

            return;
        }

        // from the nearest minute: the command starts a little later than the minute does, and a pause counted
        // from the exact time would end just after the run it is meant for
        $availableAt = Carbon::now()->roundMinute()->addMinutes($this->getPause($queueMessage->attempts));
        $this->queueMessageRepository->markAttempted($queueMessage, $error, $availableAt);
    }

    private function fail(QueueMessage $queueMessage, string $error): void
    {
        // another process has the message now, its result is the one to report
        if (!$this->queueMessageRepository->markFailed($queueMessage, $error)) {
            return;
        }

        // without the body: it contains the text of private messages
        Log::error('Queue message has failed', [
            'id' => $queueMessage->id,
            'queue' => $queueMessage->queue,
            'attempts' => $queueMessage->attempts,
            'error' => $error,
        ]);
    }

    private function getPause(int $attempts): int
    {
        $lastIndex = \count(config()->array('queue.messages.pauses')) - 1;

        return config()->integer('queue.messages.pauses.' . \min($attempts - 1, $lastIndex));
    }

    /**
     * PostgreSQL rejects NUL and broken UTF-8, and then the error would reach the client.
     */
    private function getErrorText(\Throwable $exception): string
    {
        $text = \str_replace("\0", '', \mb_scrub($exception::class . ': ' . $exception->getMessage()));

        return \mb_substr($text, 0, self::MAX_ERROR_LENGTH);
    }

    /**
     * A closed channel is the only error of the protocol that is caused by the message itself.
     */
    private function isBrokerUnavailable(\Throwable $exception): bool
    {
        return $exception instanceof AMQPExceptionInterface && !$exception instanceof AMQPProtocolChannelException;
    }
}
