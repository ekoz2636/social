<?php

declare(strict_types=1);

namespace App\Events;

use App\Http\Resources\MessageSent as MessageSentResource;
use App\Models\Dialog;
use App\Models\Message;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageSent implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public MessageSentResource $receiverMessage;

    private string $channel;

    /**
     * @param Dialog  $dialog          dialog of the sender
     * @param Message $receiverMessage the receiver's copy of the message that has just been sent
     */
    public function __construct(Dialog $dialog, Message $receiverMessage)
    {
        $this->channel = $dialog->getChannelName() ?? throw new \LogicException("Dialog {$dialog->id} has no partner dialog");

        // the copy is passed in, not looked up: the newest row of the partner dialog may belong to another request
        if ($receiverMessage->dialog_id !== $dialog->partner_dialog_id) {
            throw new \LogicException("Message {$receiverMessage->id} does not belong to the partner dialog of dialog {$dialog->id}");
        }

        $this->receiverMessage = new MessageSentResource($receiverMessage);
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel($this->channel);
    }

    public function broadcastAs(): string
    {
        return 'message-sent';
    }
}
