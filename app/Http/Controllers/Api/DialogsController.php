<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Resources\Dialog as DialogResource;
use App\Http\Resources\DialogDetails;
use App\Http\Resources\EmptyResource;
use App\Http\Resources\User as UserResource;
use App\Models\Dialog;
use App\Repositories\Dialog\DialogRepositoryInterface;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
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
        $user = $this->currentUser();

        $offset = $request->integer('offset');
        $dialogs = $this->dialogRepository->chunk($user->id, $offset);

        return DialogResource::collection($dialogs)->additional([
            'owner' => (new UserResource($user)),
        ]);
    }

    public function show(int $id): JsonResource
    {
        $dialog = Dialog::query()->findOrFail($id);
        if ($dialog->owner_id !== $this->currentUser()->id) {
            throw new AccessDeniedHttpException('You are not allowed to view this dialog');
        }

        $dialog->load(['partner' => fn(Relation $query) => $query->withoutGlobalScope(SoftDeletingScope::class)]);

        return new DialogDetails($dialog);
    }

    #[BodyParameter('id', required: true, type: 'int')]
    public function delete(Request $request): JsonResource
    {
        $dialogId = (int) $request->post('id');
        $ownerId = Dialog::query()->select('owner_id')->where('id', $dialogId)->value('owner_id');
        $user = $this->currentUser();
        if ($user->id !== $ownerId) {
            throw new AccessDeniedHttpException('You are not allowed to delete this dialog');
        }

        $this->dialogRepository->delete($dialogId);

        return new EmptyResource($request);
    }

    #[BodyParameter('id', required: true, type: 'int')]
    public function restore(Request $request): JsonResource
    {
        $dialogId = (int) $request->post('id');
        $ownerId = Dialog::withTrashed()->select('owner_id')->where('id', $dialogId)->value('owner_id');
        $user = $this->currentUser();
        if ($user->id !== $ownerId) {
            throw new AccessDeniedHttpException('You are not allowed to restore this dialog');
        }

        $this->dialogRepository->restore($dialogId);

        return new EmptyResource($request);
    }
}
