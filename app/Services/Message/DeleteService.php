<?php

declare(strict_types=1);

namespace App\Services\Message;

use App\Models\Dialog;
use App\Models\Message;
use App\Models\User;
use App\Repositories\Dialog\DialogRepositoryInterface;
use App\Repositories\Message\MessageRepositoryInterface;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class DeleteService
{
    private MessageRepositoryInterface $messageRepository;

    private DialogRepositoryInterface $dialogRepository;

    public function __construct(MessageRepositoryInterface $messageRepository, DialogRepositoryInterface $dialogRepository)
    {
        $this->messageRepository = $messageRepository;
        $this->dialogRepository = $dialogRepository;
    }

    /**
     * @param int[] $ids
     */
    public function delete(array $ids): void
    {
        /** @var User $user */
        $user = Auth::user();

        // ids that are unknown or already deleted are skipped: only the rows checked here may be changed below
        $messages = Message::query()->whereIn('id', $ids)->get(['id', 'dialog_id', 'owner_id']);
        /** @var list<int> $dialogIds */
        $dialogIds = $messages->pluck('dialog_id')->unique()->values()->all();
        if (\count($dialogIds) === 0) {
            throw new NotFoundHttpException('Found no dialogs for presented messages');
        } elseif (\count($dialogIds) > 1) {
            throw new BadRequestHttpException('It is not allowed to delete messages from several dialogs per one request');
        }

        if ($messages->contains(fn(Message $message) => $message->owner_id !== $user->id)) {
            throw new AccessDeniedHttpException('You are not allowed to delete these messages');
        }

        $dialogId = $dialogIds[0];
        // a deleted dialog keeps its messages until it is restored
        /** @var Dialog $dialog */
        $dialog = Dialog::query()->findOrFail($dialogId, ['owner_id']);
        // the dialog is changed below, so owning the messages is not enough
        if ($dialog->owner_id !== $user->id) {
            throw new AccessDeniedHttpException('You are not allowed to delete these messages');
        }

        /** @var list<int> $messageIds */
        $messageIds = $messages->pluck('id')->all();
        $this->messageRepository->massDelete($dialogId, $user->id, $messageIds);

        $this->dialogRepository->updateUpdatedAt($dialogId);
    }
}
