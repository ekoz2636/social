<?php

declare(strict_types=1);

namespace App\Repositories\User;

use App\Dto\User\SaveDto;
use App\Dto\User\SettingsSaveDto;
use App\Models\User;
use Illuminate\Http\UploadedFile;

interface UserRepositoryInterface
{
    public function save(int $userId, SaveDto $saveDto): User;

    public function changePassword(int $userId, string $password): User;

    public function saveSettings(int $userId, SettingsSaveDto $settingsSaveDto): User;

    public function uploadAvatar(UploadedFile $avatar): string;

    public function deleteAvatar(User $user): void;

    public function delete(int $userId): User;

    public function restore(int $userId): User;
}
