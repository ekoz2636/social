<?php

declare(strict_types=1);

namespace App\Broadcasting;

use App\Models\Dialog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class DialogChannel
{
    public function join(User $user, int $dialogIdOne, int $dialogIdTwo): bool
    {
        /** @var User $user */
        $user = Auth::user();

        return Dialog::query()
            ->whereIn('id', [$dialogIdOne, $dialogIdTwo])
            ->where('owner_id', $user->id)
            ->exists();
    }
}
