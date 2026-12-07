<?php

namespace App\Jobs\Billing;

use App\Models\Billing\TenantSubscription;
use App\Services\Billing\SubscriptionService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Hourly (routes/console.php): issues renewal invoices that are due, applies scheduled
 * downgrades and persists status changes (dispatching SubscriptionExpired). Access checks
 * never wait for this job — they compute the status from the dates — so a late run only
 * delays emails and invoices. One failing restaurant never stops the rest.
 */
class ProcessSubscriptionsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public function handle(SubscriptionService $subscriptions): void
    {
        TenantSubscription::acrossTenants()->orderBy('id')->chunkById(200, function ($chunk) use ($subscriptions): void {
            foreach ($chunk as $subscription) {
                try {
                    $subscriptions->issueRenewalIfDue($subscription);
                    $subscriptions->sync($subscription);
                } catch (Throwable $e) {
                    Log::error('billing.process_failed', ['subscription_id' => $subscription->id, 'error' => $e->getMessage()]);
                    report($e);
                }
            }
        });
    }
}
