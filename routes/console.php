<?php

use App\Jobs\Analytics\AggregateAnalyticsJob;
use App\Jobs\Analytics\CleanupReportExportsJob;
use App\Jobs\Analytics\GenerateDailyAnalyticsJob;
use App\Jobs\Billing\ProcessSubscriptionsJob;
use App\Jobs\Billing\SendSubscriptionRemindersJob;
use App\Jobs\Campaign\ExpireCouponsJob;
use App\Jobs\Campaign\ProcessCampaignSchedulesJob;
use App\Jobs\Customer\CleanupExpiredVerificationCodesJob;
use App\Jobs\Customer\EraseInactiveCustomersJob;
use App\Jobs\Feedback\ApplyFeedbackRetentionJob;
use App\Jobs\Loyalty\ExpireLoyaltyPointsJob;
use App\Jobs\Loyalty\ExpireRewardClaimsJob;
use App\Jobs\Loyalty\ReconcileLoyaltyJob;
use App\Jobs\Operations\DatabaseBackupJob;
use App\Jobs\Operations\VerifyBackupJob;
use App\Jobs\Qr\CleanupExpiredVisitorSessionsJob;
use App\Services\Platform\ScheduledTaskMonitor;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Billing (ADR-0014). Requires the scheduler: * * * * * php artisan schedule:run
Schedule::job(new ProcessSubscriptionsJob)->hourly()->withoutOverlapping()->name('billing:process-subscriptions');
Schedule::job(new SendSubscriptionRemindersJob)->dailyAt('08:00')->withoutOverlapping()->name('billing:send-reminders');

// Customer portal (ADR-0017): remove expired anonymous visitor sessions.
Schedule::job(new CleanupExpiredVisitorSessionsJob)->dailyAt('03:10')->withoutOverlapping()->name('qr:cleanup-visitor-sessions');

// Campaigns (ADR-0018 §12): start and end campaigns on their dates; expire unused vouchers.
Schedule::job(new ProcessCampaignSchedulesJob)->everyMinute()->withoutOverlapping()->name('campaigns:process-schedules');
Schedule::job(new ExpireCouponsJob)->everyFiveMinutes()->withoutOverlapping()->name('campaigns:expire-coupons');

// Customers (ADR-0019 §8): expired codes and sessions hourly; retention of inactive customers.
Schedule::job(new CleanupExpiredVerificationCodesJob)->hourly()->withoutOverlapping()->name('customers:cleanup-verification-codes');
Schedule::job(new EraseInactiveCustomersJob)->dailyAt('03:40')->withoutOverlapping()->name('customers:erase-inactive');

// Loyalty (ADR-0020 §8, §11, §19).
Schedule::job(new ExpireLoyaltyPointsJob)->hourly()->withoutOverlapping()->name('loyalty:expire-points');
Schedule::job(new ExpireRewardClaimsJob)->everyFiveMinutes()->withoutOverlapping()->name('loyalty:expire-reward-claims');
Schedule::job(new ReconcileLoyaltyJob)->dailyAt('04:10')->withoutOverlapping()->name('loyalty:reconcile');

// Analytics, exports and feedback retention (ADR-0021 §3, §8, §21).
Schedule::job(new AggregateAnalyticsJob)->hourlyAt(7)->withoutOverlapping()->name('analytics:hourly');
Schedule::job(new GenerateDailyAnalyticsJob)->dailyAt('02:20')->withoutOverlapping()->name('analytics:daily');
Schedule::job(new CleanupReportExportsJob)->hourlyAt(37)->withoutOverlapping()->name('analytics:cleanup-exports');
Schedule::job(new ApplyFeedbackRetentionJob)->dailyAt('04:30')->withoutOverlapping()->name('feedback:retention');

// Backups (SRS §13 DatabaseBackupJob, ADR-0022 §2). On the sync connection: they run inside
// schedule:run, not the 40-second queue worker. The restore check runs only when configured.
Schedule::job(new DatabaseBackupJob, null, 'sync')->dailyAt('01:40')->withoutOverlapping(120)->name('backups:daily');
Schedule::job(new VerifyBackupJob, null, 'sync')->weeklyOn(0, '05:10')->withoutOverlapping(120)
    ->when(fn () => (string) config('backup.verify_database') !== '')->name('backups:verify');

// Queue worker for hosts without a persistent process (SRS §13, ADR-0022 §5): started every
// minute by the scheduler (after the other tasks of that minute), never two at once (the mutex
// lasts 2 minutes if a worker dies), and
// stopped after 50 seconds. retry_after (DB_QUEUE_RETRY_AFTER, 90) stays above --timeout (40).
if ((bool) config('operations.scheduled_queue_worker')) {
    Schedule::command('queue:work database --stop-when-empty --max-time=50 --timeout=40 --tries=3 --sleep=3')
        ->everyMinute()->withoutOverlapping(2)->name('queue:worker');
}

// Heartbeat (ADR-0021 §18): every scheduled task records when the scheduler queued it; the
// queue worker records how it ended (AppServiceProvider). Tasks are listed in
// config/operations.php with their expected interval.
foreach (Schedule::events() as $event) {
    /** @var Event $event */
    $task = $event->description;
    if (is_string($task) && array_key_exists($task, (array) config('operations.scheduled_tasks', []))) {
        $event->before(fn () => app(ScheduledTaskMonitor::class)->dispatched($task));
    }
}
