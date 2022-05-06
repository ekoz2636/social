<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Dto\User\SettingsSaveDto;
use App\Dto\User\SaveDto;
use App\Http\Requests\User\ChangePasswordRequest;
use App\Http\Requests\User\EditSaveRequest;
use App\Http\Requests\User\SettingsSaveRequest;
use App\Http\Resources\User as UserResource;
use App\Models\User;
use App\Repositories\User\UserRepositoryInterface;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ProfileController extends BaseApiController
{
    public function editSave(EditSaveRequest $request, UserRepositoryInterface $userRepository): JsonResource
    {
        /** @var User $user */
        $user = Auth::user();

        $editSaveDto = SaveDto::createFromRequest($request);
        $user = DB::transaction(function () use ($userRepository, $user, $editSaveDto) {
            return $userRepository->save($user, $editSaveDto);
        });

        return new UserResource($user);
    }

    public function changePassword(ChangePasswordRequest $request, UserRepositoryInterface $userRepository): JsonResource
    {
        /** @var User $user */
        $user = Auth::user();
        $user = DB::transaction(function () use ($userRepository, $user, $request) {
            return $userRepository->changePassword($user, $request->post('new_password'));
        });

        return new UserResource($user);
    }

    public function settingsSave(SettingsSaveRequest $request, UserRepositoryInterface $userRepository): JsonResource
    {
        /** @var User $user */
        $user = Auth::user();

        $settingsSaveDto = SettingsSaveDto::createFromRequest($request);
        $user = DB::transaction(function () use ($userRepository, $user, $settingsSaveDto) {
            return $userRepository->saveSettings($user, $settingsSaveDto);
        });

        return new UserResource($user);
    }
}