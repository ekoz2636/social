<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Exceptions\MessageAddToIndexException;
use App\Models\Message;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class MessageAddToIndex implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const STATUS_CREATED = 'created';
    private const STATUS_UPDATED = 'updated';
    private const STATUSES_SUCCESS = [
        self::STATUS_CREATED,
        self::STATUS_UPDATED,
    ];

    private Message $message;
    public $tries = 5;
    public $backoff = 5;

    public function __construct(Message $message)
    {
        $this->message = $message;
    }

    public function handle(): void
    {
        $result = $this->message->addToIndex();
        if (!\in_array($result['result'], self::STATUSES_SUCCESS)) {
            throw new MessageAddToIndexException('Could not add message to index', 500);
        }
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
