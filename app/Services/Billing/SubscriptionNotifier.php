<?php

namespace App\Services\Billing;

use App\Enums\Billing\SubscriptionStatus;
use App\Models\Billing\TenantSubscription;
use App\Models\Tenancy\Tenant;
use App\Notifications\Billing\SubscriptionReminderNotification;
use Illuminate\Support\Facades\DB;

/**
 * Sends the owner's subscription emails once each per period (ADR-0014 decision 6).
 * reminders_sent keys are "<kind>@<ends_at timestamp>", so a renewed or extended period
 * starts with a clean slate without clearing anything.
 */
class SubscriptionNotifier
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    /** Called daily. Returns the kind sent, if any. */
    public function remind(TenantSubscription $subscription): ?string
    {
        if ($subscription->ends_at === null) {
            return null;
        }

        $status = $this->subscriptions->effectiveStatus($subscription);

        if ($status === SubscriptionStatus::Grace) {
            return $this->once($subscription, 'grace', SubscriptionReminderNotification::GRACE, $subscription->grace_ends_at);
        }

        if ($subscription->cancel_at_period_end || ! in_array($status, [SubscriptionStatus::Trialing, SubscriptionStatus::Active], true)) {
            return null;
        }

        $days = (int) ceil(now()->diffInSeconds($subscription->ends_at) / 86400);
        $due = collect((array) config('billing.reminder_days', [7, 3, 1]))->map(fn ($d) => (int) $d)
            ->filter(fn (int $d) => $days <= $d)->sort()->values();

        if ($due->isEmpty()) {
            return null;
        }

        // Send only the most urgent reminder; the larger ones are marked as passed.
        return $this->once($subscription, 'before_'.$due->first(), SubscriptionReminderNotification::BEFORE_END, $subscription->ends_at,
            $due->slice(1)->map(fn (int $d) => 'before_'.$d)->all());
    }

    /** Called by the SubscriptionExpired listener. */
    public function restricted(TenantSubscription $subscription): ?string
    {
        return $this->once($subscription, 'restricted', SubscriptionReminderNotification::RESTRICTED, null);
    }

    /** @param  list<string>  $alsoMark */
    private function once(TenantSubscription $subscription, string $key, string $kind, $date, array $alsoMark = []): ?string
    {
        $period = '@'.$subscription->ends_at?->getTimestamp();

        $send = DB::transaction(function () use ($subscription, $key, $alsoMark, $period): bool {
            $locked = TenantSubscription::acrossTenants()->whereKey($subscription->id)->lockForUpdate()->first();
            $sent = (array) ($locked?->reminders_sent ?? []);

            if ($locked === null || isset($sent[$key.$period])) {
                return false;
            }

            foreach ([$key, ...$alsoMark] as $k) {
                $sent[$k.$period] = now()->toIso8601String();
            }
            // Written without the tenant scope: jobs run outside any restaurant context.
            TenantSubscription::acrossTenants()->whereKey($locked->id)->update(['reminders_sent' => json_encode($sent)]);

            return true;
        });

        if (! $send) {
            return null;
        }

        $tenant = Tenant::query()->find($subscription->tenant_id);
        $owner = $tenant?->owners()->with('user')->first()?->user;

        if ($tenant === null || $owner === null) {
            return null;
        }

        $owner->notify(new SubscriptionReminderNotification($kind, $tenant->name, $tenant->slug, $date, (bool) $subscription->is_trial, $tenant->locale));

        return $key;
    }
}
