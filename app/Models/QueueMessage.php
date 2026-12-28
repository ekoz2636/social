<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\TimestampsFormat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A message for the queue, written in the same transaction as the data it is about.
 *
 * @property int $id
 * @property string $queue
 * @property string $body base64 of the serialized job: it contains NUL bytes, which PostgreSQL does not store in a text
 * @property string $body_hash
 * @property string $status
 * @property int $attempts attempts that have been started
 * @property string $available_at when the message may be taken; for IN_PROGRESS, when the attempt is considered interrupted
 * @property string|null $last_error kept after a success
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class QueueMessage extends Model
{
    use MassPrunable;
    use TimestampsFormat;

    public const string AVAILABLE = 'available';
    public const string IN_PROGRESS = 'in_progress';
    public const string ATTEMPTED = 'attempted';
    public const string SUCCESS = 'success';
    public const string FAILED = 'failed';

    /**
     * Exactly the statuses of the partial unique index: with any other set the index is not used.
     */
    public const array UNFINISHED = [self::AVAILABLE, self::IN_PROGRESS, self::ATTEMPTED];

    protected $fillable = [
        'queue',
        'body',
        'body_hash',
        'status',
        'attempts',
        'available_at',
        'last_error',
        self::CREATED_AT,
        self::UPDATED_AT,
    ];

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()
            ->whereIn('status', [self::SUCCESS, self::FAILED])
            ->where(self::UPDATED_AT, '<', Carbon::now()->subDays(config()->integer('queue.messages.keep_days')));
    }
}
