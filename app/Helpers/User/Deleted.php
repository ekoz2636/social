<?php

declare(strict_types=1);

namespace App\Helpers\User;

use App\Http\Resources\User as UserResource;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

class Deleted
{
    private const DELETED_PROFILE_CACHE_KEY = 'profile_deleted';

    public static function getDeletedProfilePage(User $user, bool $isCurrentUser): string
    {
        $cacheKey = $isCurrentUser ? self::DELETED_PROFILE_CACHE_KEY . '_self' : 'guest';
        $deletedProfileText = self::getDeletedText($isCurrentUser);

        $pageContent = Cache::get($cacheKey);
        if (!\is_string($pageContent) || $pageContent === '') {
            $user->avatar = Avatar::getDeletedAvatar();
            $pageContent = view('profile.deleted', [
                'user' => (new UserResource($user)),
                'isCurrentUser' => $isCurrentUser,
                'text' => $deletedProfileText,
            ])->render();

            Cache::put($cacheKey, $pageContent, 10080);
        }

        return $pageContent;
    }

    public static function getDeletedText(bool $isCurrentUser): string
    {
        return ($isCurrentUser) ?
            'The page was deleted. You can restore it: ' :
            'The page was deleted.';
    }
}
