<?php

namespace App\Console;

use App\Console\Commands\BackupDatabase;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

use App\Console\Commands\UpdatePageviews;
use App\Console\Commands\SyncActieOccurrences;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        //
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->command(UpdatePageviews::class)
            ->dailyAt('01:00')
            ->appendOutputTo(storage_path('logs/update_pageviews.log'));

        // Generate the dates of recurring acties for the coming months
        $schedule->command(SyncActieOccurrences::class)
            ->dailyAt('00:30')
            ->appendOutputTo(storage_path('logs/sync_actie_occurrences.log'));

        $schedule->command(BackupDatabase::class)
            ->weeklyOn(1, '02:00')
            ->appendOutputTo(storage_path('logs/backup_database.log'));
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
