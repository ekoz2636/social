<?php

declare(strict_types=1);

namespace App\Http\Requests\Message;

use Illuminate\Foundation\Http\FormRequest;

class SendRequest extends FormRequest
{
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
            'dialogId' => ['required', 'integer'],
            'text' => ['required', 'string'],
        ];
    }

    public function getDialogId(): int
    {
        return (int) $this->post('dialogId');
    }

    public function getText(): string
    {
        return $this->post('text');
    }
}
