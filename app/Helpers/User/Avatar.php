<?php

declare(strict_types=1);

namespace App\Helpers\User;

class Avatar
{
    public const MIME_TYPES = ['jpeg', 'png', 'jpg', 'gif', 'svg'];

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

    public static function getAvatarPublicPath(?string $filename = null): string
    {
        return storage_path('app/public/' . self::getAvatarRelativePath($filename));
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
