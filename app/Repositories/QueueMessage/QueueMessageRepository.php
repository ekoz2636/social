<?php

declare(strict_types=1);

namespace App\Repositories\QueueMessage;

use App\Models\QueueMessage;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class QueueMessageRepository implements QueueMessageRepositoryInterface
{
    private const int CHUNK_SIZE = 1000;

    public function add(string $queue, string $body, string $bodyHash): ?int
    {
        $now = $this->now();

        // the conflict columns are not passed: PostgreSQL does not match them with a partial index
        $id = DB::table(new QueueMessage()->getTable())
            ->insertOrIgnoreReturning([
                'queue' => $queue,
                'body' => $body,
                'body_hash' => $bodyHash,
                'status' => QueueMessage::AVAILABLE,
                'attempts' => 0,
                'available_at' => $now,
                QueueMessage::CREATED_AT => $now,
                QueueMessage::UPDATED_AT => $now,
            ], ['id'])
            ->value('id');

        return \is_int($id) ? $id : null;
    }

    /**
     * @return list<int>
     */
    public function getDueIds(int $maxAttempts, int $limit): array
    {
        /** @var list<int> $ids */
        $ids = QueueMessage::query()
            ->whereIn('status', QueueMessage::UNFINISHED)
            ->where('available_at', '<=', $this->now())
            ->where('attempts', '<', $maxAttempts)
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->all();

        return $ids;
    }

    /**
     * @return Collection<int, QueueMessage>
     */
    public function getExhausted(int $maxAttempts): Collection
    {
        return QueueMessage::query()
            ->select(['id', 'queue', 'status', 'attempts'])
            ->whereIn('status', QueueMessage::UNFINISHED)
            ->where('available_at', '<=', $this->now())
            ->where('attempts', '>=', $maxAttempts)
            ->orderBy('id')
            ->get();
    }

    public function claim(int $id, int $leaseMinutes): ?QueueMessage
    {
        // a conditional UPDATE, not a row lock: a parallel process rechecks the condition and finds nothing
        $claimed = QueueMessage::query()
            ->where('id', $id)
            ->whereIn('status', QueueMessage::UNFINISHED)
            ->where('available_at', '<=', $this->now())
            ->increment('attempts', 1, [
                'status' => QueueMessage::IN_PROGRESS,
                'available_at' => $this->format(Carbon::now()->addMinutes($leaseMinutes)),
                QueueMessage::UPDATED_AT => $this->now(),
            ]);

        return $claimed === 0 ? null : QueueMessage::query()->findOrFail($id);
    }

    public function markSuccess(int $id, int $attempts): void
    {
        $this->finishAttempt($id, $attempts, ['status' => QueueMessage::SUCCESS]);
    }

    public function markAttempted(int $id, int $attempts, string $error, Carbon $availableAt): void
    {
        $this->finishAttempt($id, $attempts, [
            'status' => QueueMessage::ATTEMPTED,
            'last_error' => $error,
            'available_at' => $this->format($availableAt),
        ]);
    }

    public function markFailed(int $id, int $attempts, string $error): bool
    {
        return $this->finishAttempt($id, $attempts, ['status' => QueueMessage::FAILED, 'last_error' => $error]);
    }

    public function requeueFailed(): int
    {
        $requeued = 0;
        $messages = QueueMessage::query()
            ->select(['id'])
            ->where('status', QueueMessage::FAILED)
            ->lazyById(self::CHUNK_SIZE);

        foreach ($messages as $message) {
            $requeued += QueueMessage::query()
                ->where('id', $message->id)
                ->where('status', QueueMessage::FAILED)
                // the unique index allows only one unfinished message with the same body
                ->whereNotExists(static fn(Builder $query) => $query
                    ->from('queue_messages', 'waiting')
                    ->whereColumn('waiting.queue', 'queue_messages.queue')
                    ->whereColumn('waiting.body_hash', 'queue_messages.body_hash')
                    ->whereIn('waiting.status', QueueMessage::UNFINISHED))
                ->update([
                    'status' => QueueMessage::AVAILABLE,
                    'attempts' => 0,
                    'available_at' => $this->now(),
                    QueueMessage::UPDATED_AT => $this->now(),
                ]);
        }

        return $requeued;
    }

    public function countFailed(): int
    {
        return QueueMessage::query()->where('status', QueueMessage::FAILED)->count();
    }

    /**
     * The message may have been taken again after the lease expired: a late process must not overwrite the newer attempt.
     *
     * @param array<string, string> $values
     */
    private function finishAttempt(int $id, int $attempts, array $values): bool
    {
        return QueueMessage::query()
            ->where('id', $id)
            ->whereIn('status', QueueMessage::UNFINISHED)
            ->where('attempts', $attempts)
            ->update([...$values, QueueMessage::UPDATED_AT => $this->now()]) > 0;
    }

    /**
     * The time of the application, not of the database: tests replace it.
     */
    private function now(): string
    {
        return $this->format(Carbon::now());
    }

    private function format(Carbon $time): string
    {
        return $time->format(Carbon::DEFAULT_TO_STRING_FORMAT);
    }
}
