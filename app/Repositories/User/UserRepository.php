<?php

declare(strict_types=1);

namespace App\Repositories\User;

use App\Dto\User\SaveDto;
use App\Dto\User\SettingsSaveDto;
use App\Helpers\User\Avatar;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class UserRepository implements UserRepositoryInterface
{
    public function save(int $userId, SaveDto $saveDto): User
    {
        $user = User::query()->findOrFail($userId);
        $user->first_name = $saveDto->getFirstname();
        $user->last_name = $saveDto->getLastname();
        $user->about = $saveDto->getAbout();
        $user->date_of_birth = $saveDto->getDateOfBirth();

        $oldAvatar = $user->avatar;
        if ($saveDto->getAvatar() !== null) {
            $user->avatar = $this->uploadAvatar($saveDto->getAvatar());
        }

        $user->save();

        // a rollback must leave the old file in place
        if ($user->avatar !== $oldAvatar) {
            DB::afterCommit(fn() => $this->deleteAvatar($oldAvatar));
        }

        return $user;
    }

    public function changePassword(int $userId, string $password): User
    {
        $user = User::query()->findOrFail($userId);
        $user->password = bcrypt($password);
        $user->save();

        return $user;
    }

    public function saveSettings(int $userId, SettingsSaveDto $settingsSaveDto): User
    {
        $user = User::query()->findOrFail($userId);
        if ($settingsSaveDto->getEmail() !== null) {
            $user->email = $settingsSaveDto->getEmail();
        }

        $user->visibility_mode = $settingsSaveDto->getVisibilityMode();
        $user->save();

        return $user;
    }

    public function delete(int $userId): User
    {
        $user = User::query()->findOrFail($userId);
        $user->delete();

        return $user;
    }

    public function restore(int $userId): User
    {
        $user = User::withTrashed()->findOrFail($userId);
        $user->restore();

        return $user;
    }

    private function uploadAvatar(UploadedFile $avatar): string
    {
        $path = $avatar->storeAs(Avatar::getAvatarRelativePath(), $avatar->hashName());
        if ($path === false) {
            throw new \RuntimeException('Failed to store the avatar');
        }

        return $path;
    }

    private function deleteAvatar(string $avatar): void
    {
        if (Avatar::isUploaded($avatar)) {
            Storage::delete($avatar);
        }
    }
}
