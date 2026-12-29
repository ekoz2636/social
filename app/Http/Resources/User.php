<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Helpers\User\Avatar;
use App\Models\User as UserModel;
use App\Utils\Email;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class User extends AbstractResource
{
    /**
     * @param Request $request
     *
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        /** @var UserModel $user */
        $user = $this->resource;
        $dateOfBirth = isset($user->date_of_birth) ? Carbon::createFromFormat('Y-m-d', $user->date_of_birth) : null;

        return [
            'id' => $user->id,
            'firstName' => $user->first_name,
            'lastName' => $user->last_name,
            /** @var int|null */
            'dayOfBirth' => $dateOfBirth->day ?? null,
            /** @var int|null */
            'monthOfBirth' => $dateOfBirth->month ?? null,
            /** @var int|null */
            'yearOfBirth' => $dateOfBirth->year ?? null,
            'about' => $user->about,
            'avatar' => $user->trashed() ? Avatar::getDeletedAvatar() : Avatar::getUrl($user->avatar),
            'email' => Email::obfuscateEmail($user->email),
            'visibilityMode' => $user->visibility_mode,
            'deletedAt' => $user->deleted_at,
        ];
    }
}
