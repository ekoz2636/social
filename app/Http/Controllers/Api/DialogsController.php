<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Resources\Dialog as DialogResource;
use App\Http\Resources\EmptyResource;
use App\Http\Resources\User as UserResource;
use App\Models\Dialog;
use App\Models\User;
use App\Repositories\Dialog\DialogRepositoryInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class DialogsController extends BaseApiController
{
    protected DialogRepositoryInterface $dialogRepository;

    public function __construct(DialogRepositoryInterface $dialogRepository)
    {
        $this->dialogRepository = $dialogRepository;
    }

    public function chunk(Request $request): JsonResource
    {
        /** @var User $user */
        $user = Auth::user();

        $offset = $request->integer('offset');
        $dialogs = $this->dialogRepository->chunk($user->id, $offset);

        return DialogResource::collection($dialogs)->additional([
            'owner' => (new UserResource($user)),
        ]);
    }

    public function delete(Request $request): JsonResource
    {
        $dialogId = (int) $request->post('id');
        $ownerId = Dialog::query()->select('owner_id')->where('id', $dialogId)->value('owner_id');
        /** @var User $user */
        $user = Auth::user();
        if ($user->id !== $ownerId) {
            throw new AccessDeniedHttpException('You are not allowed to delete this dialog');
        }

        $this->dialogRepository->delete($dialogId);

        return new EmptyResource($request);
    }

    public function restore(Request $request): JsonResource
    {
        $dialogId = (int) $request->post('id');
        $ownerId = Dialog::withTrashed()->select('owner_id')->where('id', $dialogId)->value('owner_id');
        /** @var User $user */
        $user = Auth::user();
        if ($user->id !== $ownerId) {
            throw new AccessDeniedHttpException('You are not allowed to restore this dialog');
        }

        $this->dialogRepository->restore($dialogId);

        return new EmptyResource($request);
    }
}
