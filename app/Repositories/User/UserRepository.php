<?php

declare(strict_types=1);

namespace App\Repositories\User;

use App\Dto\User\SaveDto;
use App\Dto\User\SettingsSaveDto;
use App\Helpers\User\Avatar;
use App\Models\User;
use App\Utils\Email;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class UserRepository implements UserRepositoryInterface
{
    public function save(User $user, SaveDto $saveDto): User
    {
        $user->first_name = $saveDto->getFirstname();
        $user->last_name = $saveDto->getLastname();
        $user->about = $saveDto->getAbout();
        $user->date_of_birth = $saveDto->getDateOfBirth();

        if ($saveDto->getAvatar() !== null) {
            $this->deleteAvatar($user);
            $user->avatar = $this->uploadAvatar($saveDto->getAvatar());
        }

        $user->save();

        return $user;
    }

    public function changePassword(User $user, string $password): User
    {
        $user->password = bcrypt($password);
        $user->save();

        return $user;
    }

    public function saveSettings(User $user, SettingsSaveDto $settingsSaveDto): User
    {
        if ($settingsSaveDto->getEmail() !== Email::obfuscateEmail($user->email)) {
            $user->email = $settingsSaveDto->getEmail();
        }

        $user->visibility_mode = $settingsSaveDto->getVisibilityMode();
        $user->save();

        return $user;
    }

    public function uploadAvatar(UploadedFile $avatar): string
    {
        $path = $avatar->storeAs(Avatar::getAvatarRelativePath(), $avatar->hashName());
        if ($path === false) {
            throw new \RuntimeException('Failed to store the avatar');
        }

        return Storage::url($path);
    }

    public function deleteAvatar(User $user): void
    {
        $filename = \basename($user->avatar);
        Storage::delete(Avatar::getAvatarRelativePath($filename));
    }

    public function delete(User $user): void
    {
        $user->delete();
    }

    public function restore(User $user): User
    {
        $user->restore();

        return $user;
    }
}
