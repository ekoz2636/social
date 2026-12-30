<?php

declare(strict_types=1);

namespace App\Http\Requests\Message;

use Illuminate\Foundation\Http\FormRequest;

class DeleteRequest extends FormRequest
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
            'ids' => ['required', 'array'],
            'ids.*' => ['required', 'integer'],
        ];
    }

    /**
     * @return int[]
     */
    public function getIds(): array
    {
        /** @var array<int|string> $ids */
        $ids = $this->post('ids');

        return \array_map(intval(...), $ids);
    }
}
