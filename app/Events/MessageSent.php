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
     * @param Dialog $dialog dialog of the sender
     */
    public function __construct(Dialog $dialog)
    {
        $this->channel = $dialog->getChannelName() ?? throw new \LogicException("Dialog {$dialog->id} has no partner dialog");

        $receiverMessage = Message::query()
            ->where(['dialog_id' => $dialog->partner_dialog_id])
            ->orderByDesc('id')
            ->firstOrFail(['id', 'dialog_id', 'owner_id', 'text', 'created_at']);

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
