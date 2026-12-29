<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class UsersAvatarToPath extends Migration
{
    private const string UPLOADED_URL = '^(https?://[^/]+)?/storage/images/avatars/[^/]+$';

    public function up(): void
    {
        DB::table('users')
            ->whereRaw('avatar ~ ?', [self::UPLOADED_URL])
            ->update(['avatar' => DB::raw("substring(avatar from 'images/avatars/.+$')")]);
    }

    public function down(): void
    {
        // the host of absolute URLs is not restored
        DB::table('users')
            ->where('avatar', 'like', 'images/avatars/%')
            ->update(['avatar' => DB::raw("'/storage/' || avatar")]);
    }
}
