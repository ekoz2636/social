<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Dto\Message\SentMessagesDto;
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
use App\Services\QueueMessage\EnqueueService;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class MessagesController extends BaseApiController
{
    private MessageRepositoryInterface $messageRepository;

    private SendService $sendService;

    private DeleteService $deleteService;

    private EnqueueService $enqueueService;

    public function __construct(
        MessageRepositoryInterface $messageRepository,
        SendService $sendService,
        DeleteService $deleteService,
        EnqueueService $enqueueService,
    ) {
        $this->messageRepository = $messageRepository;
        $this->sendService = $sendService;
        $this->deleteService = $deleteService;
        $this->enqueueService = $enqueueService;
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

    /**
     * @throws NotFoundHttpException   for OpenAPI: Scramble does not see what the transaction closure throws
     * @throws BadRequestHttpException for OpenAPI, for the same reason
     */
    public function delete(DeleteRequest $request): EmptyResource
    {
        DB::transaction(function () use ($request) {
            $this->deleteService->delete($request->getIds());
        });

        return new EmptyResource($request);
    }

    /**
     * @throws ModelNotFoundException for OpenAPI: Scramble does not see what the transaction closure throws
     */
    public function send(SendRequest $request): JsonResponse
    {
        $user = $this->currentUser();

        $sent = DB::transaction(function () use ($user, $request): SentMessagesDto {
            $sent = $this->sendService->send($user->id, $request->getDialogId(), $request->getText());

            // read after sending: SendService creates the partner dialog if it did not exist
            $event = new MessageSent(Dialog::query()->findOrFail($request->getDialogId()), $sent->getPartnerMessage());
            // what event() does, but the message is saved together with the data
            $this->enqueueService->enqueue(new BroadcastEvent($event), 'default');

            return $sent;
        });

        return new MessageResource($sent->getMessage())->response()->setStatusCode(JsonResponse::HTTP_CREATED);
    }

    private function getPartner(int $dialogId, User $owner): User
    {
        $dialog = Dialog::withTrashed()->where('owner_id', $owner->id)->findOrFail($dialogId);

        return User::withTrashed()->findOrFail($dialog->partner_id);
    }
}
