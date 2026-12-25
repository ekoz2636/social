<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\User;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class NotMatchCurrentPassword implements Rule
{
    /**
     * {@inheritDoc}
     */
    public function passes($attribute, $value): bool
    {
        /** @var User $user */
        $user = Auth::user();

        return !\is_string($value) || !Hash::check($value, $user->password);
    }

    /**
     * {@inheritDoc}
     */
    public function message(): string
    {
        return 'Current password is the same as :attribute.';
    }
}
