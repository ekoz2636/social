<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    use HasDateOfBirth;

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

    public function getEmail(): string
    {
        return $this->string('email')->toString();
    }

    public function getPassword(): string
    {
        return $this->string('password')->toString();
    }

    public function getFirstName(): string
    {
        return $this->string('firstName')->toString();
    }

    public function getLastName(): string
    {
        return $this->string('lastName')->toString();
    }
}
