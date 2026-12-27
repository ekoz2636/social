<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\TimestampsFormat;
use Database\Factories\DialogFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $owner_id
 * @property int $partner_id
 * @property int|null $partner_dialog_id
 * @property Carbon|null $deleted_at
 * @property User $owner
 * @property User $partner
 * @property Collection<int, Message> $messages
 * @property Message|null $latestMessage
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Dialog extends Model
{
    /** @use HasFactory<DialogFactory> */
    use HasFactory;
    use SoftDeletes;
    use TimestampsFormat;

    public $timestamps = true;

    protected $fillable = [
        'owner_id',
        'partner_id',
        'partner_dialog_id',
        self::CREATED_AT,
        self::UPDATED_AT,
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
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'dialog_id');
    }

    /**
     * @return HasOne<Message, $this>
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class, 'dialog_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * Both copies of a dialog share one channel. There is no channel until the partner gets their copy.
     */
    public function getChannelName(): ?string
    {
        if ($this->partner_dialog_id === null) {
            return null;
        }

        return \sprintf('dialog.%d.%d', min($this->id, $this->partner_dialog_id), max($this->id, $this->partner_dialog_id));
    }
}
