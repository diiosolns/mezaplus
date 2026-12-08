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

/*
| Platform operations (Phase 11, ADR-0021 §18). Every scheduled task with the interval it is
| expected to run at and the queued job it dispatches. The scheduler records the dispatch
| (last_started_at); the queue worker records the finish (success or failure) through the
| queue events, so the health screen shows both a stalled scheduler and a stalled worker.
*/
return [
    'scheduled_tasks' => [
        'billing:process-subscriptions' => ['every' => 60, 'job' => ProcessSubscriptionsJob::class],
        'billing:send-reminders' => ['every' => 1440, 'job' => SendSubscriptionRemindersJob::class],
        'qr:cleanup-visitor-sessions' => ['every' => 1440, 'job' => CleanupExpiredVisitorSessionsJob::class],
        'campaigns:process-schedules' => ['every' => 1, 'job' => ProcessCampaignSchedulesJob::class],
        'campaigns:expire-coupons' => ['every' => 5, 'job' => ExpireCouponsJob::class],
        'customers:cleanup-verification-codes' => ['every' => 60, 'job' => CleanupExpiredVerificationCodesJob::class],
        'customers:erase-inactive' => ['every' => 1440, 'job' => EraseInactiveCustomersJob::class],
        'loyalty:expire-points' => ['every' => 60, 'job' => ExpireLoyaltyPointsJob::class],
        'loyalty:expire-reward-claims' => ['every' => 5, 'job' => ExpireRewardClaimsJob::class],
        'loyalty:reconcile' => ['every' => 1440, 'job' => ReconcileLoyaltyJob::class],
        'analytics:hourly' => ['every' => 60, 'job' => AggregateAnalyticsJob::class],
        'analytics:daily' => ['every' => 1440, 'job' => GenerateDailyAnalyticsJob::class],
        'analytics:cleanup-exports' => ['every' => 60, 'job' => CleanupReportExportsJob::class],
        'feedback:retention' => ['every' => 1440, 'job' => ApplyFeedbackRetentionJob::class],
        'backups:daily' => ['every' => 1440, 'job' => DatabaseBackupJob::class],
    ] + (env('BACKUP_VERIFY_DATABASE') ? [
        'backups:verify' => ['every' => 10080, 'job' => VerifyBackupJob::class],
    ] : []),

    // Run the queue worker from the scheduler (ADR-0022 §5) instead of a second cron line.
    // Leave on for cPanel; turn off where a supervised `queue:work` runs permanently.
    'scheduled_queue_worker' => (bool) env('QUEUE_WORKER_FROM_SCHEDULER', true),

    // Queue backlog warning on the health screen (jobs waiting longer than this).
    'queue_backlog_warning_minutes' => 15,

    // Exports (ADR-0021 §8).
    'export_sync_rows' => 5000,
    'export_max_rows' => 200000,
    'export_hours' => 24,
    'export_disk' => 'local',

    // Feedback (ADR-0021 §9, §21).
    'feedback_retention_months' => 24,
    'feedback_per_ip_per_hour' => 10,
];
