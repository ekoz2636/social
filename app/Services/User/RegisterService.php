<?php

declare(strict_types=1);

namespace App\Services\User;

use App\Dto\User\RegisterDto;
use App\Helpers\User\Avatar;
use App\Helpers\User\Visibility;
use App\Models\User;

class RegisterService
{
    public function register(RegisterDto $registerDto): User
    {
        $user = new User([
            'email' => $registerDto->getEmail(),
            'password' => bcrypt($registerDto->getPassword()),
            'first_name' => $registerDto->getFirstName(),
            'last_name' => $registerDto->getLastName(),
            'date_of_birth' => $registerDto->getDateOfBirth(),
            'avatar' => Avatar::getDefaultAvatar(),
            'about' => '',
            'visibility_mode' => Visibility::VISIBILITY_VISIBLE,
        ]);

        $user->save();

        return $user;
    }
}
