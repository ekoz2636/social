<?php

declare(strict_types=1);

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Support\Facades\Hash;

class NotMatchCurrentPassword implements Rule
{
    /**
     * {@inheritDoc}
     */
    public function passes($attribute, $value)
    {
        return !Hash::check($value, auth()->user()->password);
    }

    /**
     * {@inheritDoc}
     */
    public function message()
    {
        return 'Current password is the same as :attribute.';
    }
}
