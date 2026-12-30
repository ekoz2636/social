<?php

declare(strict_types=1);

namespace App\Services\Message;

use App\Models\Dialog;
use App\Models\Message;
use App\Models\User;
use App\Repositories\Dialog\DialogRepositoryInterface;
use App\Repositories\Message\MessageRepositoryInterface;
use Illuminate\Support\Facades\Auth;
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

        // unknown, foreign and already deleted ids are skipped: only the rows checked here may be changed below
        $messages = Message::query()->where('owner_id', $user->id)->whereIn('id', $ids)->get(['id', 'dialog_id']);
        /** @var list<int> $dialogIds */
        $dialogIds = $messages->pluck('dialog_id')->unique()->values()->all();
        if (\count($dialogIds) === 0) {
            throw new NotFoundHttpException('Found no dialogs for presented messages');
        } elseif (\count($dialogIds) > 1) {
            throw new BadRequestHttpException('It is not allowed to delete messages from several dialogs per one request');
        }

        $dialogId = $dialogIds[0];
        // locked, so that a message sent at the same moment does not lose its updated_at
        Dialog::query()->where('owner_id', $user->id)->lockForUpdate()->findOrFail($dialogId, ['id']);

        /** @var list<int> $messageIds */
        $messageIds = $messages->pluck('id')->all();
        $this->messageRepository->massDelete($dialogId, $user->id, $messageIds);

        $this->dialogRepository->updateUpdatedAt($dialogId);
    }
}
