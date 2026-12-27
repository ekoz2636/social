<?php

declare(strict_types=1);

namespace App\Console\Commands\Elasticsearch;

use App\Models\Message;
use App\Services\Elasticsearch\MessageIndex;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

class CreateIndex extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'elasticsearch:createIndex';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Recreate the Elasticsearch index of messages and fill it from the database.';

    public function handle(MessageIndex $messageIndex): void
    {
        $messageIndex->recreate();

        // deleted messages would take places in the pages of the search
        Message::query()
            ->select(MessageIndex::COLUMNS)
            ->chunkById(1000, static fn(Collection $messages) => $messageIndex->add($messages));

        $messageIndex->refresh();

        $this->info('Index of messages has been created!');
    }
}
