<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User as UserModel;

class Partner extends AbstractResource
{
    /**
     * {@inheritDoc}
     */
    public function toArray($request): array
    {
        /** @var UserModel $partner */
        $partner = $this->resource;

        return [
            'id' => $partner->id,
            'firstName' => $partner->first_name,
            'lastName' => $partner->last_name,
            'avatar' => $partner->avatar,
            'visibilityMode' => $partner->visibility_mode,
        ];
    }
}
