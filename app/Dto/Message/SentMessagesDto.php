<?php

declare(strict_types=1);

namespace App\Dto\Message;

use App\Models\Message;

class SentMessagesDto
{
    private Message $message;

    private Message $partnerMessage;

    public function __construct(Message $message, Message $partnerMessage)
    {
        $this->message = $message;
        $this->partnerMessage = $partnerMessage;
    }

    /**
     * The sender's copy.
     */
    public function getMessage(): Message
    {
        return $this->message;
    }

    /**
     * The receiver's copy.
     */
    public function getPartnerMessage(): Message
    {
        return $this->partnerMessage;
    }
}
