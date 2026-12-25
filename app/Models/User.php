<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\User\Visibility;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Auth\Authenticatable as AuthenticableTrait;
use App\Helpers\User\Avatar;

/**
 * @property int $id
 * @property string $first_name
 * @property string $last_name
 * @property string $email
 * @property string $avatar
 * @property string $date_of_birth
 * @property string $about
 * @property int $visibility_mode
 * @property \DateTime $deleted_at
 * @property string $password
 * @property \DateTime|string $created_at
 * @property \DateTime|string $updated_at
 */
class User extends Model implements Authenticatable
{
    use AuthenticableTrait;
    use HasFactory;
    use Notifiable;
    use SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'avatar',
        'date_of_birth',
        'about',
        'visibility_mode',
        'password',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'remember_token',
    ];

    /**
     * PostgreSQL compares strings case-sensitively, so emails are stored in lower case.
     */
    public function setEmailAttribute(string $email): void
    {
        $this->attributes['email'] = \mb_strtolower($email);
    }

    public function dialogs(): HasMany
    {
        return $this->hasMany(Dialog::class, 'owner_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'owner_id');
    }

    public function fillDefaultAttributes(): void
    {
        $this->avatar = Avatar::getDefaultAvatar();
        $this->about = '';
        $this->visibility_mode = Visibility::VISIBILITY_VISIBLE;
    }

    public function isCurrent(): bool
    {
        /** @var User $authUser */
        $authUser = Auth::user();
        if (!$authUser) {
            return false;
        }

        return $this->id === $authUser->id;
    }
}
