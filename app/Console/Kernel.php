<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Laravel\Sanctum\PersonalAccessToken;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('telescope:prune --hours=24')->daily();
        $schedule->command('horizon:snapshot')->everyFiveMinutes();

        // Logins that ended by themselves.
        $schedule->call(fn () => PersonalAccessToken::whereRaw('coalesce(last_used_at, created_at) < ?', [now()->subDays((int) config('sanctum.idle_days'))])->delete())
            ->name('ended-logins')->daily();

        // Subscription
        $schedule->command('billing:execute-hourly-subscriptions')->everyMinute();
        $schedule->command('execute-credit-reminder')->daily();

        $schedule->command('servers:continue-upgrades')->everyMinute();
        $schedule->command('servers:settle-creations')->everyFiveMinutes()->withoutOverlapping(10);

        // User Wallet Reminder
        $schedule->command('execute:wallet-reminder')->daily();
        $schedule->command('execute:auto-recharge')->hourly();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
