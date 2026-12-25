<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Message as MessageModel;
use Illuminate\Http\Request;

class Message extends AbstractResource
{
    /**
     * @param Request $request
     *
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        /** @var MessageModel $message */
        $message = $this->resource;

        return [
            'id' => $message->id,
            'type' => (bool) $message->type,
            'text' => $message->text,
            'readAt' => $message->read_at,
            'createdAt' => $message->created_at,
            'updatedAt' => $message->updated_at,
        ];
    }
}
