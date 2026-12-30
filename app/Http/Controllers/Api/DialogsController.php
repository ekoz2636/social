<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Dialog\DialogIdRequest;
use App\Http\Resources\Dialog as DialogResource;
use App\Http\Resources\DialogDetails;
use App\Http\Resources\EmptyResource;
use App\Http\Resources\User as UserResource;
use App\Models\Dialog;
use App\Repositories\Dialog\DialogRepositoryInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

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

    /**
     * @throws ModelNotFoundException for OpenAPI: Scramble does not see it behind with() and where()
     */
    public function show(int $id): JsonResource
    {
        $dialog = Dialog::query()
            ->with(['partner' => fn(Relation $query) => $query->withoutGlobalScope(SoftDeletingScope::class)])
            ->where('owner_id', $this->currentUser()->id)
            ->findOrFail($id);

        return new DialogDetails($dialog);
    }

    /**
     * @throws ModelNotFoundException for OpenAPI: Scramble does not see what the repository throws
     */
    public function delete(DialogIdRequest $request): JsonResource
    {
        $this->dialogRepository->delete($request->getId(), $this->currentUser()->id);

        return new EmptyResource($request);
    }

    /**
     * @throws ModelNotFoundException for OpenAPI: Scramble does not see what the repository throws
     */
    public function restore(DialogIdRequest $request): JsonResource
    {
        $this->dialogRepository->restore($request->getId(), $this->currentUser()->id);

        return new EmptyResource($request);
    }
}
