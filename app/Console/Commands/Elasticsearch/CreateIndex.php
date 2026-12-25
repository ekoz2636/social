<?php

declare(strict_types=1);

namespace App\Console\Commands\Elasticsearch;

use Elasticquent\ElasticquentCollection;
use Elasticquent\ElasticquentTrait;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

class CreateIndex extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'elasticsearch:createIndex {model : Model name to create index}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create Elasticsearch index for specific model.';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    public function handle(): void
    {
        $modelName = $this->argument('model');
        $uses = class_uses($modelName);
        if (!in_array(ElasticquentTrait::class, $uses)) {
            $this->error("$modelName is not elasticquent model or does not exist.");
            die;
        }

        /** @var ElasticquentTrait|Model $instance */
        $instance = new $modelName();
        try {
            $instance::deleteIndex();
            $this->info('Existed index has been deleted.');
        } catch (\Throwable $exception) {}

        $instance::createIndex();

        $instance::putMapping();
        $this->info("Mapping for $modelName created.");

        $esParams = $instance->getBasicEsParams();
        $mapping = $instance::getMapping();
        $columnsToIndex = array_keys($mapping[$esParams['index']]['mappings'][$esParams['type']]['properties']);

        $instance::withTrashed()
            // the key is required: it becomes the document _id
            ->select([$instance->getKeyName(), ...$columnsToIndex])
            ->chunk(1000, function (ElasticquentCollection $chunk) {
                $result = $chunk->addToIndex();
                if (array_key_exists('errors', $result) && $result['errors'] !== false ) {
                    $msg = $result['items'][0]['index']['error']['reason'] ?? 'There was an error while adding rows to index.';
                    $info = print_r($result['items'][0]['index']['error'], true) ?? [];
                    $this->error($msg);
                    $this->info($info);
                }
            });

        $this->info("Index for $modelName has been created!");
    }
}
