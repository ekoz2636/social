<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\Helpers\User\Visibility;
use Illuminate\Foundation\Http\FormRequest;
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

    public function rules(): array
    {
        return [
            'visibilityMode' => [Rule::in(\array_keys(Visibility::getVisibilityOptions()))],
            'email' => ['email'],
        ];
    }
}
