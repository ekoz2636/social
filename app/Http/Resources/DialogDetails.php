<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Helpers\User\Visibility;
use App\Models\Dialog as DialogModel;
use Illuminate\Http\Request;

/**
 * @property DialogModel $resource
 */
class DialogDetails extends AbstractResource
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
            // Private broadcast channel without the "private-" prefix, null until the first message is sent
            'channel' => $dialog->getChannelName(),
        ];
    }
}
