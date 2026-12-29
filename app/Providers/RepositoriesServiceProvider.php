<?php

declare(strict_types=1);

namespace App\Providers;

use App\Repositories\Dialog\DialogRepository;
use App\Repositories\Dialog\DialogRepositoryInterface;
use App\Repositories\Message\MessageRepository;
use App\Repositories\Message\MessageRepositoryInterface;
use App\Repositories\QueueMessage\QueueMessageRepository;
use App\Repositories\QueueMessage\QueueMessageRepositoryInterface;
use App\Repositories\User\UserRepository;
use App\Repositories\User\UserRepositoryInterface;
use Illuminate\Support\ServiceProvider;

class RepositoriesServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->app->bind(
            DialogRepositoryInterface::class,
            DialogRepository::class
        );

        $this->app->bind(
            MessageRepositoryInterface::class,
            MessageRepository::class
        );

        $this->app->bind(
            QueueMessageRepositoryInterface::class,
            QueueMessageRepository::class
        );

        $this->app->bind(
            UserRepositoryInterface::class,
            UserRepository::class
        );
    }
}
