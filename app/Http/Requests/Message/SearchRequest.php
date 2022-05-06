<?php

declare(strict_types=1);

namespace App\Http\Requests\Message;

use Illuminate\Foundation\Http\FormRequest;

class SearchRequest extends FormRequest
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
            'dialogId' => ['required', 'integer'],
            'text' => ['required', 'string'],
            'offset' => ['integer'],
        ];
    }

    public function getDialogId(): int
    {
        return (int) $this->get('dialogId');
    }

    public function getText(): string
    {
        return $this->get('text');
    }

    public function getOffset(): int
    {
        return (int) $this->get('offset');
    }
}
