<?php

declare(strict_types=1);

namespace App\Repositories\QueueMessage;

use App\Models\QueueMessage;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

interface QueueMessageRepositoryInterface
{
    /**
     * @return int|null null for a duplicate
     */
    public function add(string $queue, string $body, string $bodyHash): ?int;

    /**
     * @return list<int>
     */
    public function getDueIds(int $maxAttempts, int $limit): array;

    /**
     * @return Collection<int, QueueMessage>
     */
    public function getExhausted(int $maxAttempts): Collection;

    /**
     * @return QueueMessage|null null if another process has it
     */
    public function claim(int $id, int $leaseMinutes): ?QueueMessage;

    public function markSuccess(int $id, int $attempts): void;

    public function markAttempted(int $id, int $attempts, string $error, Carbon $availableAt): void;

    /**
     * @return bool false if another process has it
     */
    public function markFailed(int $id, int $attempts, string $error): bool;

    public function requeueFailed(): int;

    public function countFailed(): int;
}
