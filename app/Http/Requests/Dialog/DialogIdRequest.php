<?php

declare(strict_types=1);

namespace App\Http\Requests\Dialog;

use Illuminate\Foundation\Http\FormRequest;

class DialogIdRequest extends FormRequest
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
            'id' => ['required', 'integer'],
        ];
    }

    public function getId(): int
    {
        return $this->integer('id');
    }
}
