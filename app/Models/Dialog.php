<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\TimestampsFormat;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $owner_id
 * @property int $partner_id
 * @property int $partner_dialog_id
 * @property \DateTime $deleted_at
 * @property User $owner
 * @property User $partner
 * @property Message[] $messages
 * @property Message $latestMessage
 * @property \DateTime $created_at
 * @property \DateTime $updated_at
 */
class Dialog extends Model
{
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

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'partner_id');
    }

    public function messages(): hasMany
    {
        return $this->hasMany(Message::class, 'dialog_id');
    }

    public function latestMessage(): hasOne
    {
        return $this->hasOne(Message::class, 'dialog_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
