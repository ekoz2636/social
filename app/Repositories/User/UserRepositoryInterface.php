<?php

declare(strict_types=1);

namespace App\Repositories\User;

use App\Dto\User\SaveDto;
use App\Dto\User\SettingsSaveDto;
use App\Models\User;
use Illuminate\Http\UploadedFile;

interface UserRepositoryInterface
{
    public function save(User $user, SaveDto $saveDto): User;

    public function changePassword(User $user, string $password): User;

    public function saveSettings(User $user, SettingsSaveDto $settingsSaveDto): User;

    public function uploadAvatar(UploadedFile $avatar): string;

    public function deleteAvatar(User $user): void;

    public function delete(User $user): void;

    public function restore(User $user): User;
}
