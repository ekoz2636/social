<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\TimestampsFormat;
use Elasticquent\ElasticquentTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $dialog_id
 * @property int $owner_id
 * @property int $partner_id
 * @property bool $type
 * @property string $text
 * @property \DateTime $read_at
 * @property \DateTime $deleted_at
 * @property User $owner
 * @property User $partner
 * @property Dialog $dialog
 * @property \DateTime $created_at
 * @property \DateTime $updated_at
 */
class Message extends Model
{
    use ElasticquentTrait;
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

    protected $mappingProperties = [
        'text' => [
          'type' => 'text',
          'analyzer' => 'standard',
        ],
        'dialog_id' => [
            'type' => 'text',
            'analyzer' => 'standard',
        ],
        self::CREATED_AT => [
            'type' => 'date',
        ],
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'partner_id');
    }

    public function dialog(): BelongsTo
    {
        return $this->belongsTo(Dialog::class, 'dialog_id');
    }

    public function getIndexDocumentData(): array
    {
        return array_intersect_key($this->toArray(), $this->getMappingProperties());
    }
}
