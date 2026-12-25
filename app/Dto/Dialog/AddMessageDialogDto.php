<?php

declare(strict_types=1);

namespace App\Dto\Dialog;

use App\Models\Dialog;

class AddMessageDialogDto
{
    private int $dialogId;

    private ?int $partnerDialogId;

    private int $ownerId;

    private int $partnerId;

    public function __construct(int $dialogId, ?int $partnerDialogId, int $ownerId, int $partnerId)
    {
        $this->dialogId = $dialogId;
        $this->partnerDialogId = $partnerDialogId;
        $this->ownerId = $ownerId;
        $this->partnerId = $partnerId;
    }

    public static function createFromModel(Dialog $dialog): self
    {
        return new self($dialog->id, $dialog->partner_dialog_id, $dialog->owner_id, $dialog->partner_id);
    }

    public static function createFromPartnerDto(self $dto): self
    {
        $partnerDialogId = $dto->getPartnerDialogId();
        if ($partnerDialogId === null) {
            throw new \InvalidArgumentException('Partner dialog does not exist');
        }

        return new self($partnerDialogId, $dto->getDialogId(), $dto->getPartnerId(), $dto->getOwnerId());
    }

    public function getDialogId(): int
    {
        return $this->dialogId;
    }

    public function getPartnerDialogId(): ?int
    {
        return $this->partnerDialogId;
    }

    public function getOwnerId(): int
    {
        return $this->ownerId;
    }

    public function getPartnerId(): int
    {
        return $this->partnerId;
    }
}
