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
        // otherwise nothing runs without Redis
        Schedule::withoutInterruptionPolling();

        // no withoutOverlapping(): its lock needs Redis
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
