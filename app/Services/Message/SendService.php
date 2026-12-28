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

        $addMessageDialogDto = AddMessageDialogDto::createFromModel($dialog);

        if ($addMessageDialogDto->getPartnerDialogId() === null) {
            $partnerDialog = $this->dialogRepository->create($addMessageDialogDto->getPartnerId(), $addMessageDialogDto->getOwnerId(), $addMessageDialogDto->getDialogId());

            $addPartnerMessageDialogDto = AddMessageDialogDto::createFromModel($partnerDialog);
        } else {
            $addPartnerMessageDialogDto = AddMessageDialogDto::createFromPartnerDto($addMessageDialogDto);
        }

        $message = $this->messageRepository->add($addMessageDialogDto, $text, Message::OUTGOING);
        $this->dialogRepository
            ->updateUpdatedAt($dialogId, $message->created_at->format(Carbon::DEFAULT_TO_STRING_FORMAT));
        $partnerMessage = $this->messageRepository->add($addPartnerMessageDialogDto, $text, Message::INCOMING);
        $this->dialogRepository
            ->updateUpdatedAt($addPartnerMessageDialogDto->getDialogId(), $partnerMessage->created_at->format(Carbon::DEFAULT_TO_STRING_FORMAT));

        return new SentMessagesDto($message, $partnerMessage);
    }
}
