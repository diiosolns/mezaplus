<?php

use App\Jobs\Billing\ProcessSubscriptionsJob;
use App\Jobs\Billing\SendSubscriptionRemindersJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Billing (ADR-0014). Requires the scheduler: * * * * * php artisan schedule:run
Schedule::job(new ProcessSubscriptionsJob)->hourly()->withoutOverlapping()->name('billing:process-subscriptions');
Schedule::job(new SendSubscriptionRemindersJob)->dailyAt('08:00')->withoutOverlapping()->name('billing:send-reminders');
