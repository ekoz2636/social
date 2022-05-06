<?php

declare(strict_types=1);

namespace App\Events;

use App\Http\Resources\MessageSent as MessageSentResource;
use App\Models\Message;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

class MessageSent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public MessageSentResource $receiverMessage;

    private int $dialogIdOne;

    private int $dialogIdTwo;

    public function __construct(Message $ownerMessage, int $dialogIdOne, int $dialogIdTwo)
    {
        $this->dialogIdOne = $dialogIdOne;
        $this->dialogIdTwo= $dialogIdTwo;

        $receiverDialogId = $ownerMessage->dialog_id === $dialogIdTwo ? $dialogIdOne : $dialogIdTwo;
        $receiverMessage = Message::query()
            ->where(['dialog_id' => $receiverDialogId])
            ->orderByDesc('id')
            ->firstOrFail(['id', 'dialog_id', 'owner_id', 'text', 'created_at']);

        $this->receiverMessage = new MessageSentResource($receiverMessage);
    }

    public function broadcastOn()
    {
        return new PrivateChannel("dialog.$this->dialogIdOne.$this->dialogIdTwo");
    }

    public function broadcastAs()
    {
        return 'message-sent';
    }
}
