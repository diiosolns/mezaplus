<?php

namespace App\Listeners\Billing;

use App\Events\Billing\SubscriptionExpired;
use App\Models\Billing\TenantSubscription;
use App\Services\Billing\SubscriptionNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;

/** SRS §10.2 "SubscriptionExpired → notify owner" (once per period). Queued. */
class NotifyOwnerOfSubscriptionExpiry implements ShouldQueue
{
    public int $tries = 3;

    public function __construct(private readonly SubscriptionNotifier $notifier) {}

    public function handle(SubscriptionExpired $event): void
    {
        $subscription = TenantSubscription::acrossTenants()->find($event->subscriptionId);

        if ($subscription !== null) {
            $this->notifier->restricted($subscription);
        }
    }
}
