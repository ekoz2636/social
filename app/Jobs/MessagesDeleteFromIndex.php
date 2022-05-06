<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Exceptions\MessagesDeleteFromIndexException;
use Elasticquent\ElasticquentCollection;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class MessagesDeleteFromIndex implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private ElasticquentCollection $messages;

    public $tries = 5;
    public $backoff = 5;

    public function __construct(ElasticquentCollection $messages)
    {
        $this->messages = $messages;
    }

    public function handle(): void
    {
        $result = $this->messages->deleteFromIndex();
        if (isset($result['errors']) && $result['errors'] !== false) {
            throw new MessagesDeleteFromIndexException('Could not delete messages from index', 500);
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error($exception->getMessage());
    }
}
