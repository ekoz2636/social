<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\User\Avatar;
use App\Helpers\User\Visibility;
use Database\Factories\UserFactory;
use Illuminate\Auth\Authenticatable as AuthenticableTrait;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * @property int $id
 * @property string $first_name
 * @property string $last_name
 * @property string $email
 * @property string $avatar
 * @property string|null $date_of_birth
 * @property string|null $about
 * @property int $visibility_mode
 * @property Carbon|null $deleted_at
 * @property string $password
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class User extends Model implements Authenticatable
{
    use AuthenticableTrait;
    /** @use HasFactory<UserFactory> */
    use HasFactory;
    use Notifiable;
    use SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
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
     * @var list<string>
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

    /**
     * @return HasMany<Dialog, $this>
     */
    public function dialogs(): HasMany
    {
        return $this->hasMany(Dialog::class, 'owner_id');
    }

    /**
     * @return HasMany<Message, $this>
     */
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
        /** @var User|null $authUser */
        $authUser = Auth::user();
        if ($authUser === null) {
            return false;
        }

        return $this->id === $authUser->id;
    }
}
