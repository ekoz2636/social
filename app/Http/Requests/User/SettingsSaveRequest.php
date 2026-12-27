<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\Helpers\User\Visibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class SettingsSaveRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * An empty email means "do not change it".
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
            'visibilityMode' => ['required', Rule::in(\array_keys(Visibility::getVisibilityOptions()))],
            'email' => ['nullable', 'email', Rule::unique('users', 'email')->ignore(Auth::id())],
        ];
    }

    public function getEmail(): ?string
    {
        return $this->input('email') !== null ? $this->string('email')->toString() : null;
    }
}
