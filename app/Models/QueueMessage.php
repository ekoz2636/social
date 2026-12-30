<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\TimestampsFormat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $queue
 * @property string $body base64: a serialized job contains NUL bytes
 * @property string $body_hash
 * @property string $status
 * @property int $attempts
 * @property string $available_at for IN_PROGRESS, the end of the lease
 * @property string|null $last_error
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

    /** Must match the partial unique index. */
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
