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
        $dialog = Dialog::query()
            ->where('owner_id', $userId)
            ->findOrFail($dialogId, ['id', 'owner_id', 'partner_id', 'partner_dialog_id']);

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
     * Locks both copies in id order: parallel sends would deadlock or create two partner dialogs.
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

        // created by a parallel request while this one waited; its id is greater, so the lock order is kept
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
