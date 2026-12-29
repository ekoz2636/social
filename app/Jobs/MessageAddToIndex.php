<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Message;
use App\Services\Elasticsearch\MessageIndex;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class MessageAddToIndex implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private Message $message;
    public int $tries = 5;
    public int $backoff = 5;

    public function __construct(Message $message)
    {
        $this->message = $message;
    }

    public function handle(MessageIndex $messageIndex): void
    {
        // a retried job may run after the message has been deleted and removed from the index
        if ($this->message->trashed()) {
            return;
        }

        $messageIndex->add([$this->message]);
    }

    public function uniqueId(): string
    {
        return (string) $this->message->id;
    }

    public function failed(\Throwable $exception): void
    {
        Log::error($exception->getMessage());
    }
}
