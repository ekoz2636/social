<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\Rules\MatchCurrentPassword;
use App\Rules\NotMatchCurrentPassword;
use Illuminate\Foundation\Http\FormRequest;

class ChangePasswordRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', new MatchCurrentPassword()],
            'new_password' => ['required', 'string', 'min:6', new NotMatchCurrentPassword()],
            /** @var string */
            'new_password_confirmation' => ['required', 'same:new_password'],
        ];
    }
}
