<?php

declare(strict_types=1);

namespace App\Services\QueueMessage;

use App\Repositories\QueueMessage\QueueMessageRepositoryInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;

/**
 * Must be a singleton: collects the messages of one transaction.
 */
class EnqueueService
{
    /** @var list<int> */
    private array $ids = [];

    public function __construct(
        private readonly QueueMessageRepositoryInterface $queueMessageRepository,
        private readonly PublishService $publishService,
    ) {}

    /**
     * Drops duplicates of unfinished jobs, so it does not suit jobs like "recalculate X".
     */
    public function enqueue(ShouldQueue $job, string $queue): void
    {
        $body = \serialize($job);
        $id = $this->queueMessageRepository->add($queue, \base64_encode($body), \hash('sha256', $body));
        if ($id === null) {
            return;
        }

        $this->ids[] = $id;
        // registered every time: ids left by a rollback do not mean there is a callback; the first one publishes everything
        DB::afterCommit(function (): void {
            [$ids, $this->ids] = [$this->ids, []];
            $this->publishService->publish($ids);
        });
    }
}
