<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Elasticsearch\MessageIndex;
use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\ClientBuilder;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

class ElasticsearchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Client::class, static fn(): Client => ClientBuilder::create()
            ->setHosts(config()->array('elasticsearch.hosts'))
            ->setRetries(config()->integer('elasticsearch.retries'))
            ->build());

        $this->app->singleton(MessageIndex::class, static fn(Application $app): MessageIndex => new MessageIndex(
            $app->make(Client::class),
            config()->string('elasticsearch.indices.messages')
        ));
    }
}
