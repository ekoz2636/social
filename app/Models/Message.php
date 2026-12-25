<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\TimestampsFormat;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $dialog_id
 * @property int $owner_id
 * @property int $partner_id
 * @property bool $type
 * @property string $text
 * @property Carbon|null $read_at
 * @property Carbon|null $deleted_at
 * @property User $owner
 * @property User $partner
 * @property Dialog $dialog
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;
    use SoftDeletes;
    use TimestampsFormat;

    public const INCOMING = false;
    public const OUTGOING = true;

    public $timestamps = true;

    protected $fillable = [
        'dialog_id',
        'owner_id',
        'partner_id',
        'text',
        'type',
        self::CREATED_AT,
        self::UPDATED_AT,
        'read_at',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'partner_id');
    }

    /**
     * @return BelongsTo<Dialog, $this>
     */
    public function dialog(): BelongsTo
    {
        return $this->belongsTo(Dialog::class, 'dialog_id');
    }
}
