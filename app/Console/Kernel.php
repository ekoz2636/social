<?php

declare(strict_types=1);

namespace App\Console;

use App\Console\Commands\QueueMessages\Publish;
use App\Models\QueueMessage;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array<int, class-string>
     */
    protected $commands = [

    ];

    /**
     * Define the application's command schedule.
     *
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // the pause signal is read from the cache: without Redis no command would be run at all
        Schedule::withoutInterruptionPolling();

        // no withoutOverlapping(): a message is taken by one process only, and the lock would depend on Redis
        $schedule->command(Publish::class)->everyMinute();
        $schedule->command('model:prune', ['--model' => [QueueMessage::class]])->daily();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
