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
        // after a timeout the replies get mixed up, so the worker must exit; docker starts it again
        LostConnectionDetector::detectUsing(static fn(\Throwable $exception): bool => $exception instanceof AMQPTimeoutException);
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->singleton(BrokerQueue::class);
        $this->app->singleton(EnqueueService::class);
    }
}
