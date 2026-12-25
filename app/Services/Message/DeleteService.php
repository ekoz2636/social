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
        /** @var list<int> $dialogIds */
        $dialogIds = Message::query()->whereIn('id', $ids)->groupBy('dialog_id')->pluck('dialog_id')->all();
        if (\count($dialogIds) === 0) {
            throw new NotFoundHttpException('Found no dialogs for presented messages');
        } elseif (\count($dialogIds) > 1) {
            throw new BadRequestHttpException('It is not allowed to delete messages from several dialogs per one request');
        }

        $dialogId = $dialogIds[0];
        /** @var Dialog $dialog */
        $dialog = Dialog::query()->findOrFail($dialogId, ['owner_id']);
        /** @var User $user */
        $user = Auth::user();
        if ($user->id !== $dialog->owner_id) {
            throw new AccessDeniedHttpException('You are not allowed to delete these messages');
        }

        $this->messageRepository->massDelete($ids);

        $this->dialogRepository->updateUpdatedAt($dialogId);
    }
}
