<?php

declare(strict_types=1);

namespace App\Helpers\User;

use App\Models\User;

class Visibility
{
    /** visibility modes */
    public const VISIBILITY_INVISIBLE = 0;
    public const VISIBILITY_PRIVATE = 1;
    public const VISIBILITY_VISIBLE = 2;

    private User $user;

    public function __construct(User $user)
    {
        $this->user = $user;
    }

    /**
     * @return array<int, string>
     */
    public static function getVisibilityOptions(): array
    {
        return [
            self::VISIBILITY_INVISIBLE => 'Invisible',
            self::VISIBILITY_PRIVATE => 'Private',
            self::VISIBILITY_VISIBLE => 'Public',
        ];
    }

    /**
     * @return array<int, array<int|string, string|null>>
     */
    public static function getVisibilityRules(): array
    {
        return [
            self::VISIBILITY_INVISIBLE => [
                'first_name',
                'last_name',
                'visibility_mode',
                'deleted_at',
            ],
            self::VISIBILITY_PRIVATE => [
                'avatar' => Avatar::getHiddenAvatar(),
            ],
            self::VISIBILITY_VISIBLE => [
                'date_of_birth' => null,
                'about' => null,
            ],
        ];
    }

    public function getUser(): User
    {
        if ($this->user->isCurrent()) {
            return $this->user;
        }

        if ($this->user->trashed()) {
            $this->user->visibility_mode = self::VISIBILITY_INVISIBLE;
        }

        for ($visMode = self::VISIBILITY_VISIBLE; $visMode > self::VISIBILITY_INVISIBLE; $visMode--) {
            if ($visMode > $this->user->visibility_mode) {
                foreach (self::getVisibilityRules()[$visMode] as $field => $val) {
                    $this->user->setAttribute((string) $field, $val);
                }
            }
        }

        if ($this->user->trashed()) {
            $this->user->avatar = Avatar::getDeletedAvatar();
        }

        return $this->user;
    }
}
