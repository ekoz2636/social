<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

/**
 * @property string $firstName
 * @property string $lastName
 * @property string $email
 * @property string $password
 * @property string $day_of_birth
 * @property string $month_of_birth
 * @property string $year_of_birth
 */
class RegisterRequest extends FormRequest
{
    use HasDateOfBirth;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Emails are stored in lower case, so a taken email must be searched in lower case too.
     */
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        if (\is_string($email)) {
            $this->merge(['email' => \mb_strtolower($email)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed'],
            'firstName' => ['required', 'string', 'min:2', 'max:255'],
            'lastName' => ['required', 'string', 'max:255'],
            /** @var int|null */
            'dayOfBirth' => ['nullable'],
            /** @var int|null */
            'monthOfBirth' => ['nullable'],
            /** @var int|null */
            'yearOfBirth' => ['nullable'],
        ];
    }
}
