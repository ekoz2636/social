<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Helpers\User\Avatar;
use App\Models\User as UserModel;
use Illuminate\Http\Request;

/**
 * @property UserModel $resource
 */
class Owner extends AbstractResource
{
    /**
     * @param Request $request
     *
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        /** @var UserModel $owner */
        $owner = $this->resource;

        return [
            'id' => $owner->id,
            'firstName' => $owner->first_name,
            'lastName' => $owner->last_name,
            'avatar' => Avatar::getUrl($owner->avatar),
        ];
    }
}
