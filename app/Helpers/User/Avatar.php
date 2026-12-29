<?php

declare(strict_types=1);

namespace App\Helpers\User;

use Illuminate\Support\Facades\Storage;

class Avatar
{
    public const MIME_TYPES = ['jpeg', 'png', 'jpg', 'gif'];

    public static function getDefaultAvatar(): string
    {
        return '/images/default_ava.png';
    }

    public static function getAvatarRelativePath(?string $filename = null): string
    {
        $path = 'images/avatars';
        $path .= $filename !== null ? DIRECTORY_SEPARATOR . $filename : '';

        return $path;
    }

    /**
     * The column holds a storage path of an uploaded avatar or a URL of a built-in image.
     */
    public static function isUploaded(string $avatar): bool
    {
        return \str_starts_with($avatar, self::getAvatarRelativePath() . '/');
    }

    public static function getUrl(string $avatar): string
    {
        return self::isUploaded($avatar) ? Storage::url($avatar) : $avatar;
    }

    public static function getHiddenAvatar(): string
    {
        return '/images/hidden.gif';
    }

    public static function getDeletedAvatar(): string
    {
        return '/images/deleted.png';
    }
}
