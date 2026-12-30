<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\Helpers\User\Visibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class SettingsSaveRequest extends FormRequest
{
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
            /** @var 0|1|2 */
            'visibilityMode' => ['required', Rule::in([Visibility::VISIBILITY_INVISIBLE, Visibility::VISIBILITY_PRIVATE, Visibility::VISIBILITY_VISIBLE])],
            'email' => ['nullable', 'email', Rule::unique('users', 'email')->ignore(Auth::id())],
        ];
    }

    /**
     * An empty email means "do not change it".
     */
    public function getEmail(): ?string
    {
        return $this->input('email') !== null ? $this->string('email')->toString() : null;
    }
}
