<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\ServiceProvider;

class BroadcastServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // `deleted` needs a user, so `auth` has to run before it
        Broadcast::routes(['middleware' => ['web', 'auth', 'deleted']]);

        require base_path('routes/channels.php');
    }
}
