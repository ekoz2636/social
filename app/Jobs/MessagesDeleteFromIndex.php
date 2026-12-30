<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Elasticsearch\MessageIndex;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class MessagesDeleteFromIndex implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** @var int[] */
    private array $ids;

    public int $tries = 5;
    public int $backoff = 5;

    /**
     * @param int[] $ids
     */
    public function __construct(array $ids)
    {
        $this->ids = $ids;
    }

    public function handle(MessageIndex $messageIndex): void
    {
        $messageIndex->delete($this->ids);
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('Messages have not been deleted from the index', [
            'ids' => $this->ids,
            'error' => $exception->getMessage(),
        ]);
    }
}
