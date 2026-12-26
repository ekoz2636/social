<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Message as MessageModel;
use Illuminate\Http\Request;

/**
 * @property MessageModel $resource
 */
class MessageSent extends AbstractResource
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
            'dialogId' => $message->dialog_id,
            'ownerId' => $message->owner_id,
            'text' => $message->text,
            'createdAt' => $message->created_at,
        ];
    }
}
