<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Helpers\User\Avatar;
use App\Models\User as UserModel;
use Illuminate\Http\Request;

/**
 * @property UserModel $resource
 */
class Partner extends AbstractResource
{
    /**
     * @param Request $request
     *
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        /** @var UserModel $partner */
        $partner = $this->resource;

        return [
            'id' => $partner->id,
            'firstName' => $partner->first_name,
            'lastName' => $partner->last_name,
            'avatar' => Avatar::getUrl($partner->avatar),
            'visibilityMode' => $partner->visibility_mode,
        ];
    }
}
