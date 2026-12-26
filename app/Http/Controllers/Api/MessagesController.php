<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Events\MessageSent;
use App\Helpers\User\Visibility;
use App\Http\Requests\Message\ChunkRequest;
use App\Http\Requests\Message\DeleteRequest;
use App\Http\Requests\Message\SearchRequest;
use App\Http\Requests\Message\SendRequest;
use App\Http\Resources\EmptyResource;
use App\Http\Resources\Message as MessageResource;
use App\Http\Resources\Owner;
use App\Http\Resources\Partner;
use App\Models\Dialog;
use App\Models\User;
use App\Repositories\Message\MessageRepositoryInterface;
use App\Services\Message\DeleteService;
use App\Services\Message\SendService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

class MessagesController extends BaseApiController
{
    private MessageRepositoryInterface $messageRepository;

    private SendService $sendService;

    private DeleteService $deleteService;

    public function __construct(MessageRepositoryInterface $messageRepository, SendService $sendService, DeleteService $deleteService)
    {
        $this->messageRepository = $messageRepository;
        $this->sendService = $sendService;
        $this->deleteService = $deleteService;
    }

    public function search(SearchRequest $request): JsonResource
    {
        $messages = $this->messageRepository->searchInDialog(
            $request->getText(),
            $request->getDialogId(),
            $request->getOffset()
        );

        $message = $messages->first();
        if ($message === null) {
            return MessageResource::collection($messages);
        }

        return MessageResource::collection($messages)->additional([
            'partner' => (new Partner(new Visibility($message->partner)->getUser())),
            'owner' => (new Owner($message->owner)),
        ]);
    }

    public function chunk(ChunkRequest $request): JsonResource
    {
        $user = $this->currentUser();
        $messages = $this->messageRepository->chunk($request->getDialogId(), $request->getOffset());
        $partner = $messages->first()->partner ?? $this->getPartner($request->getDialogId(), $user);

        return MessageResource::collection($messages)->additional([
            'partner' => (new Partner(new Visibility($partner)->getUser())),
            'owner' => (new Owner($user)),
        ]);
    }

    public function delete(DeleteRequest $request): EmptyResource
    {
        DB::transaction(function () use ($request) {
            $this->deleteService->delete($request->getIds());
        });

        return new EmptyResource($request);
    }

    public function send(SendRequest $request): JsonResponse
    {
        $user = $this->currentUser();

        $message = DB::transaction(fn() => $this->sendService->send($user->id, $request->getDialogId(), $request->getText()));

        /** @var int $partnerDialogId the partner dialog is created by SendService if it did not exist */
        $partnerDialogId = Dialog::query()->where(['id' => $request->getDialogId()])->value('partner_dialog_id');
        $ids = [$request->getDialogId(), $partnerDialogId];
        \sort($ids);
        event(new MessageSent($message, $ids[0], $ids[1]));

        return new MessageResource($message)->response()->setStatusCode(JsonResponse::HTTP_CREATED);
    }

    private function getPartner(int $dialogId, User $owner): User
    {
        $dialog = Dialog::withTrashed()->where('owner_id', $owner->id)->findOrFail($dialogId);

        return User::withTrashed()->findOrFail($dialog->partner_id);
    }
}
