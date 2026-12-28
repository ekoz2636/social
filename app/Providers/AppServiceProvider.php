<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\QueueMessage\BrokerQueue;
use App\Services\QueueMessage\EnqueueService;
use Illuminate\Database\LostConnectionDetector;
use Illuminate\Support\ServiceProvider;
use PhpAmqpLib\Exception\AMQPTimeoutException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // the reply that comes after a timeout is taken for the reply to the next request, so the channel of the worker
        // is no longer usable; on a lost connection the worker exits, and docker starts it again
        LostConnectionDetector::detectUsing(static fn(\Throwable $exception): bool => $exception instanceof AMQPTimeoutException);
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // remembers the channel that is already in the confirm mode
        $this->app->singleton(BrokerQueue::class);
        // collects the messages of one transaction
        $this->app->singleton(EnqueueService::class);
    }
}
