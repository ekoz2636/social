<?php

declare(strict_types=1);

namespace App\Http\Requests\Message;

use Illuminate\Foundation\Http\FormRequest;

class ChunkRequest extends FormRequest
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
            'dialogId' => ['required', 'integer'],
            'offset' => ['integer'],
        ];
    }

    public function getDialogId(): int
    {
        return $this->integer('dialogId');
    }

    public function getOffset(): int
    {
        return $this->integer('offset');
    }
}
