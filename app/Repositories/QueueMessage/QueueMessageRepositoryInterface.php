<?php

declare(strict_types=1);

namespace App\Repositories\QueueMessage;

use App\Models\QueueMessage;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

interface QueueMessageRepositoryInterface
{
    /**
     * @return int|null null if the same message is already waiting in the queue
     */
    public function add(string $queue, string $body, string $bodyHash): ?int;

    /**
     * @return list<int>
     */
    public function getDueIds(int $maxAttempts, int $limit): array;

    /**
     * Messages that have no attempts left but have not been finished: the last attempt was interrupted.
     *
     * @return Collection<int, QueueMessage>
     */
    public function getExhausted(int $maxAttempts): Collection;

    /**
     * Starts an attempt.
     *
     * @return QueueMessage|null null if the message is not due, for example another process has taken it
     */
    public function claim(int $id, int $leaseMinutes): ?QueueMessage;

    public function markSuccess(QueueMessage $queueMessage): void;

    public function markAttempted(QueueMessage $queueMessage, string $error, Carbon $availableAt): void;

    /**
     * @return bool false if another process has already finished the message or taken it again
     */
    public function markFailed(QueueMessage $queueMessage, string $error): bool;

    /**
     * @return int number of the messages that will be published again
     */
    public function requeueFailed(): int;

    public function countFailed(): int;
}
