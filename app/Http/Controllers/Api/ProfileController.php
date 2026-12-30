<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Dto\User\SaveDto;
use App\Dto\User\SettingsSaveDto;
use App\Helpers\User\Visibility;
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
    public function show(int $id): JsonResource
    {
        $user = User::withTrashed()->findOrFail($id);

        return new UserResource(new Visibility($user)->getUser())->additional(['isCurrentUser' => $user->isCurrent()]);
    }

    public function delete(UserRepositoryInterface $userRepository): JsonResource
    {
        return new UserResource($userRepository->delete($this->currentUser()->id));
    }

    public function restore(UserRepositoryInterface $userRepository): JsonResource
    {
        return new UserResource($userRepository->restore($this->currentUser()->id));
    }

    public function editSave(EditSaveRequest $request, UserRepositoryInterface $userRepository): JsonResource
    {
        $userId = $this->currentUser()->id;

        $editSaveDto = SaveDto::createFromRequest($request);
        $user = DB::transaction(fn() => $userRepository->save($userId, $editSaveDto));

        return new UserResource($user);
    }

    public function changePassword(ChangePasswordRequest $request, UserRepositoryInterface $userRepository): JsonResource
    {
        $userId = $this->currentUser()->id;
        $user = DB::transaction(fn() => $userRepository->changePassword($userId, $request->string('new_password')->toString()));
        // AuthenticateSession takes the password hash for the session from this instance
        Auth::setUser($user);

        return new UserResource($user);
    }

    public function settingsSave(SettingsSaveRequest $request, UserRepositoryInterface $userRepository): JsonResource
    {
        $userId = $this->currentUser()->id;

        $settingsSaveDto = SettingsSaveDto::createFromRequest($request);
        $user = DB::transaction(fn() => $userRepository->saveSettings($userId, $settingsSaveDto));

        return new UserResource($user);
    }
}
