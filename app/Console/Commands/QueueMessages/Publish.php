<?php

declare(strict_types=1);

namespace App\Console\Commands\QueueMessages;

use App\Repositories\QueueMessage\QueueMessageRepositoryInterface;
use App\Services\QueueMessage\PublishService;
use Illuminate\Console\Command;

class Publish extends Command
{
    protected $signature = 'queueMessages:publish';

    protected $description = 'Publish the queue messages that are waiting for the next attempt.';

    public function handle(PublishService $publishService, QueueMessageRepositoryInterface $queueMessageRepository): void
    {
        $publishService->failExhausted();
        $publishService->publish($queueMessageRepository->getDueIds(
            config()->integer('queue.messages.max_attempts'),
            config()->integer('queue.messages.batch')
        ));
    }
}
