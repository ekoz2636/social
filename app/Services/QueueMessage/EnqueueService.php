<?php

declare(strict_types=1);

namespace App\Services\QueueMessage;

use App\Repositories\QueueMessage\QueueMessageRepositoryInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;

/**
 * Replaces dispatch() and event(). Must be a singleton: it collects the messages of one transaction.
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
     * Writes the job in the current transaction and publishes it after the commit.
     *
     * A job equal to one that is still waiting is dropped. So do not use it for jobs like "recalculate X":
     * the first one may have already read the old data.
     */
    public function enqueue(ShouldQueue $job, string $queue): void
    {
        $body = \serialize($job);
        $id = $this->queueMessageRepository->add($queue, \base64_encode($body), \hash('sha256', $body));
        if ($id === null) {
            return;
        }

        $this->ids[] = $id;
        // registered every time: after a rollback the list keeps old ids, so it does not show whether there is a callback.
        // The first callback publishes everything, the others get an empty list
        DB::afterCommit(function (): void {
            [$ids, $this->ids] = [$this->ids, []];
            $this->publishService->publish($ids);
        });
    }
}
