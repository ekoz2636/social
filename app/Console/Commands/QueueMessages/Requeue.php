<?php

declare(strict_types=1);

namespace App\Console\Commands\QueueMessages;

use App\Repositories\QueueMessage\QueueMessageRepositoryInterface;
use Illuminate\Console\Command;

class Requeue extends Command
{
    protected $signature = 'queueMessages:requeue';

    protected $description = 'Return the failed queue messages to the queue, queueMessages:publish will publish them.';

    public function handle(QueueMessageRepositoryInterface $queueMessageRepository): void
    {
        $requeued = $queueMessageRepository->requeueFailed();

        $this->info("Requeued: {$requeued}, still failed: {$queueMessageRepository->countFailed()}.");
    }
}
