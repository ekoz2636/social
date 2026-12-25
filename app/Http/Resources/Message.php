<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Message as MessageModel;

class Message extends AbstractResource
{
    /**
     * {@inheritDoc}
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
