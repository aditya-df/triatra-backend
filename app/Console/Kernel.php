<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Laravel\Lumen\Console\Kernel as ConsoleKernel;

use App\Console\Commands\CheckSroStatus;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        Commands\CheckSroStatus::class,
        Commands\CheckSnUpdate::class,
        Commands\CheckSnCreate::class,
        Commands\SyncDataPartNumber::class,
        Commands\GetDataDelivery::class,
        Commands\GetDataFillUp::class,
        Commands\ChangeDataTicketNumber::class,
        Commands\ClearOldPhotos ::class,
        Commands\PebPermataIn ::class,
        Commands\PebPermataOut ::class,
        Commands\SyncDataOrderNumber ::class,
        Commands\UpdateActRevenueOrdNo ::class,
        Commands\MtcTechUpload ::class,
        Commands\MtcTechApproval ::class,
        Commands\MtcTechCancel ::class
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->command('Sn:update-check')->everyTenMinutes();
        $schedule->command('Sn:create-check')->everyTenMinutes();
        $schedule->command('Sro:status-check')->everyThirtyMinutes();
        $schedule->command('PartNumber:data-sync')->everyFiveMinutes();  
        // $schedule->command('CP:get-data-delivery')->everyMinute();  
        // $schedule->command('CP:get-data-fill-up')->daily();
        $schedule->command('TicketNumber:data-change')->everyMinute();
        $schedule->command('Etc:delete-photo')->daily();
        $schedule->command('OrderNumber:data-sync')->everytenMinutes();
        $schedule->command('Mtc:mtc-tech-upload')->everyFiveMinutes();
        $schedule->command('Mtc:mtc-tech-approval')->everyFiveMinutes();
    }

    protected function commands()
    {
        parent::commands();

        // Disable migrate:fresh command
        Artisan::command('migrate:fresh', function () {
            $this->error('Command "migrate:fresh" is disabled.');
        })->describe('Disabled command');
    }
}
