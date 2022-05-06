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
use App\Http\Resources\Owner;
use App\Http\Resources\Partner;
use App\Http\Resources\Message as MessageResource;
use App\Models\Dialog;
use App\Models\User;
use App\Repositories\Message\MessageRepositoryInterface;
use App\Services\Message\DeleteService;
use App\Services\Message\SendService;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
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

        if ($messages->count() === 0) {
            return MessageResource::collection($messages);
        }

        $message = $messages->first();

        return MessageResource::collection($messages)->additional([
            'partner' => (new Partner((new Visibility($message->partner))->getUser())),
            'owner' => (new Owner($message->owner)),
        ]);
    }

    public function chunk(ChunkRequest $request): JsonResource
    {
        $messages = $this->messageRepository->chunk($request->getDialogId(), $request->getOffset());
        $message = $messages->first();

        return MessageResource::collection($messages)->additional([
            'partner' => (new Partner((new Visibility($message->partner))->getUser())),
            'owner' => (new Owner($message->owner)),
        ]);
    }

    public function delete(DeleteRequest $request): EmptyResource
    {
        DB::transaction(function () use ($request) {
            $this->deleteService->delete($request->getIds());
        });

        return (new EmptyResource($request));
    }

    public function send(SendRequest $request): JsonResource
    {
        /** @var User $user */
        $user = Auth::user();

        $message = DB::transaction(function () use ($user, $request) {
            return $this->sendService->send($user->id, $request->getDialogId(), $request->getText());
        });

        $partnerDialogId = Dialog::query()->where(['id' => $request->getDialogId()])->value('partner_dialog_id');
        $ids = [$request->getDialogId(), $partnerDialogId];
        \sort($ids);
        event(new MessageSent($message, $ids[0], $ids[1]));

        return new MessageResource($message);
    }
}