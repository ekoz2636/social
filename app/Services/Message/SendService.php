<?php

declare(strict_types=1);

namespace App\Services\Message;

use App\Dto\Dialog\AddMessageDialogDto;
use App\Dto\Message\SentMessagesDto;
use App\Models\Dialog;
use App\Models\Message;
use App\Repositories\Dialog\DialogRepositoryInterface;
use App\Repositories\Message\MessageRepositoryInterface;
use Carbon\Carbon;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class SendService
{
    private MessageRepositoryInterface $messageRepository;

    private DialogRepositoryInterface $dialogRepository;

    public function __construct(MessageRepositoryInterface $messageRepository, DialogRepositoryInterface $dialogRepository)
    {
        $this->messageRepository = $messageRepository;
        $this->dialogRepository = $dialogRepository;
    }

    public function send(int $userId, int $dialogId, string $text): SentMessagesDto
    {
        /** @var Dialog $dialog */
        $dialog = Dialog::query()->findOrFail($dialogId, ['id', 'owner_id', 'partner_id', 'partner_dialog_id']);
        if ($userId !== $dialog->owner_id) {
            throw new AccessDeniedHttpException('You are not allowed to send messages here');
        }

        $addMessageDialogDto = AddMessageDialogDto::createFromModel($this->lockDialogs($dialog));
        $addPartnerMessageDialogDto = $this->getPartnerDto($addMessageDialogDto);

        $message = $this->messageRepository->add($addMessageDialogDto, $text, Message::OUTGOING);
        $this->dialogRepository
            ->updateUpdatedAt($dialogId, $message->created_at->format(Carbon::DEFAULT_TO_STRING_FORMAT));
        $partnerMessage = $this->messageRepository->add($addPartnerMessageDialogDto, $text, Message::INCOMING);
        $this->dialogRepository
            ->updateUpdatedAt($addPartnerMessageDialogDto->getDialogId(), $partnerMessage->created_at->format(Carbon::DEFAULT_TO_STRING_FORMAT));

        return new SentMessagesDto($message, $partnerMessage);
    }

    /**
     * Locks both copies of the dialog before anything is written. Opposite sends update the two rows
     * in opposite order and would deadlock; parallel first sends would both create the partner dialog.
     *
     * @return Dialog the sender's dialog as it is after the lock has been taken
     */
    private function lockDialogs(Dialog $dialog): Dialog
    {
        $ids = [$dialog->id];
        if ($dialog->partner_dialog_id !== null) {
            $ids[] = $dialog->partner_dialog_id;
        }

        $lockedDialog = $this->dialogRepository->lockForUpdate($ids)->get($dialog->id)
            ?? throw new \LogicException("Dialog {$dialog->id} disappeared while it was being locked");

        // a parallel request created the partner dialog while this one was waiting for the lock;
        // that row is newer, so its id is greater and the lock order is kept
        if ($dialog->partner_dialog_id === null && $lockedDialog->partner_dialog_id !== null) {
            $this->dialogRepository->lockForUpdate([$lockedDialog->partner_dialog_id]);
        }

        return $lockedDialog;
    }

    private function getPartnerDto(AddMessageDialogDto $addMessageDialogDto): AddMessageDialogDto
    {
        if ($addMessageDialogDto->getPartnerDialogId() !== null) {
            return AddMessageDialogDto::createFromPartnerDto($addMessageDialogDto);
        }

        $partnerDialog = $this->dialogRepository->create($addMessageDialogDto->getPartnerId(), $addMessageDialogDto->getOwnerId(), $addMessageDialogDto->getDialogId());

        return AddMessageDialogDto::createFromModel($partnerDialog);
    }
}
