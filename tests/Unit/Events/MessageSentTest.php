<?php

declare(strict_types=1);

namespace Tests\Unit\Events;

use App\Events\MessageSent;
use App\Models\Dialog;
use App\Models\Message;
use Tests\TestCase;

class MessageSentTest extends TestCase
{
    public function testReceiverCopyIsBroadcast(): void
    {
        $event = new MessageSent($this->dialog(), $this->message(8));

        $this->assertSame('private-dialog.7.8', $event->broadcastOn()->name);
        $this->assertSame('message-sent', $event->broadcastAs());
        $this->assertSame(['id', 'dialogId', 'ownerId', 'text', 'createdAt'], \array_keys($event->receiverMessage->resolve()));
        $this->assertSame('Hello', $event->receiverMessage->resolve()['text']);
    }

    public function testSenderCopyIsRejected(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Message 5 does not belong to the partner dialog of dialog 7');

        new MessageSent($this->dialog(), $this->message(7));
    }

    public function testDialogWithoutPartnerCopyIsRejected(): void
    {
        $dialog = $this->dialog();
        $dialog->partner_dialog_id = null;

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Dialog 7 has no partner dialog');

        new MessageSent($dialog, $this->message(8));
    }

    private function dialog(): Dialog
    {
        $dialog = new Dialog(['partner_dialog_id' => 8]);
        $dialog->id = 7;

        return $dialog;
    }

    private function message(int $dialogId): Message
    {
        $message = new Message(['dialog_id' => $dialogId, 'owner_id' => 2, 'text' => 'Hello', 'created_at' => '2020-01-02 03:04:05']);
        $message->id = 5;

        return $message;
    }
}
