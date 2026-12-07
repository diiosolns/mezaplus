<?php

namespace App\Jobs\Billing;

use App\Models\Billing\TenantSubscription;
use App\Services\Billing\SubscriptionNotifier;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Daily: owner reminders before the period ends and at grace start (once each per period). */
class SendSubscriptionRemindersJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public function handle(SubscriptionNotifier $notifier): void
    {
        $horizon = now()->addDays(max(array_map('intval', (array) config('billing.reminder_days', [7]))) + 1);

        TenantSubscription::acrossTenants()
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', $horizon)
            ->where(fn ($q) => $q->whereNull('grace_ends_at')->orWhere('grace_ends_at', '>', now()))
            ->orderBy('id')
            ->chunkById(200, function ($chunk) use ($notifier): void {
                foreach ($chunk as $subscription) {
                    try {
                        $notifier->remind($subscription);
                    } catch (Throwable $e) {
                        Log::error('billing.reminder_failed', ['subscription_id' => $subscription->id, 'error' => $e->getMessage()]);
                        report($e);
                    }
                }
            });
    }
}
