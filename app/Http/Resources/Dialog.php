<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Helpers\User\Visibility;
use App\Models\Dialog as DialogModel;
use Illuminate\Http\Request;

class Dialog extends AbstractResource
{
    /**
     * @param Request $request
     *
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        /** @var DialogModel $dialog */
        $dialog = $this->resource;

        return [
            'id' => $dialog->id,
            'partner' => (new Partner(new Visibility($dialog->partner)->getUser())),
            'message' => (new Message($dialog->latestMessage)),
            'deletedAt' => $dialog->deleted_at,
            'updatedAt' => $dialog->updated_at,
        ];
    }
}
