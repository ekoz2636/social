<?php

declare(strict_types=1);

namespace App\Broadcasting;

use App\Models\Dialog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class DialogChannel
{
    // same shape as the numeric ids in routes/api.php
    private const string ID_PATTERN = '/^[0-9]{1,18}$/D';

    /**
     * The ids come from the channel name as is, so they are strings and may be anything.
     */
    public function join(User $user, string $dialogIdOne, string $dialogIdTwo): bool
    {
        if (preg_match(self::ID_PATTERN, $dialogIdOne) !== 1 || preg_match(self::ID_PATTERN, $dialogIdTwo) !== 1) {
            return false;
        }

        /** @var User $user */
        $user = Auth::user();

        return Dialog::query()
            ->whereIn('id', [(int) $dialogIdOne, (int) $dialogIdTwo])
            ->where('owner_id', $user->id)
            ->exists();
    }
}
