<?php

namespace App\Services\Billing;

use App\DTOs\Billing\PlanChangeResult;
use App\Enums\Billing\InvoiceStatus;
use App\Enums\Billing\InvoiceType;
use App\Enums\Billing\SubscriptionStatus;
use App\Events\Billing\SubscriptionChanged;
use App\Events\Billing\SubscriptionExpired;
use App\Exceptions\Billing\BillingRuleViolation;
use App\Models\Billing\Invoice;
use App\Models\Billing\SubscriptionPlan;
use App\Models\Billing\TenantSubscription;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Support\Money;
use App\Support\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * SRS §10 SubscriptionService: subscription lifecycle (ADR-0014).
 *
 * trial → active → grace → restricted; payment restores access. The effective status is
 * computed from the dates on every check, so correctness never depends on the scheduler;
 * sync() (hourly job) persists transitions, applies scheduled downgrades and dispatches
 * SubscriptionExpired after commit.
 *
 * Every mutation runs in a transaction holding the subscription row lock (FOR UPDATE);
 * PaymentService takes the same lock first, so plan changes, renewals and payments on one
 * restaurant are serialised.
 */
class SubscriptionService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
        private readonly InvoiceService $invoices,
    ) {}

    // ---------------------------------------------------------------- reading

    public function current(Tenant|int $tenant): ?TenantSubscription
    {
        return TenantSubscription::acrossTenants()
            ->with(['plan', 'pendingPlan'])
            ->where('tenant_id', $tenant instanceof Tenant ? $tenant->id : $tenant)
            ->first();
    }

    /** Status from the dates (a missing subscription counts as restricted — fail closed). */
    public function effectiveStatus(?TenantSubscription $subscription, ?CarbonInterface $at = null): SubscriptionStatus
    {
        if ($subscription === null || $subscription->ends_at === null) {
            return SubscriptionStatus::Restricted;
        }

        $at ??= now();

        if ($at->lt($subscription->ends_at)) {
            return $subscription->is_trial && $subscription->trial_ends_at !== null && $at->lt($subscription->trial_ends_at)
                ? SubscriptionStatus::Trialing
                : SubscriptionStatus::Active;
        }

        if (! $subscription->cancel_at_period_end && $subscription->grace_ends_at !== null && $at->lt($subscription->grace_ends_at)) {
            return SubscriptionStatus::Grace;
        }

        return SubscriptionStatus::Restricted;
    }

    public function statusOf(Tenant|int $tenant): SubscriptionStatus
    {
        return $this->effectiveStatus($this->current($tenant));
    }

    /** The plan whose features apply now (a scheduled downgrade applies from its start). */
    public function effectivePlan(TenantSubscription $subscription, ?CarbonInterface $at = null): SubscriptionPlan
    {
        $at ??= now();

        if ($subscription->pending_plan_id !== null && $subscription->pending_plan_starts_at !== null && $at->gte($subscription->pending_plan_starts_at)) {
            return $subscription->pendingPlan;
        }

        return $subscription->plan;
    }

    /** SRS §11.3: public menus stay visible during grace; hidden once restricted (config). */
    public function publicMenuVisible(Tenant|int $tenant): bool
    {
        return match ($this->statusOf($tenant)) {
            SubscriptionStatus::Trialing, SubscriptionStatus::Active => true,
            SubscriptionStatus::Grace => (bool) config('billing.restricted.public_menu_during_grace', true),
            SubscriptionStatus::Restricted => (bool) config('billing.restricted.public_menu_when_restricted', false),
        };
    }

    // ---------------------------------------------------------------- starting

    /** Starts a trial on the plan (onboarding, backfill). */
    public function startTrial(Tenant $tenant, SubscriptionPlan $plan, ?User $actor = null): TenantSubscription
    {
        return BillingTenant::run($this->context, $tenant->id, function () use ($tenant, $plan, $actor): TenantSubscription {
            $subscription = $this->newSubscription($tenant, $plan);
            $end = now()->addDays(max(1, $plan->trial_days));
            $subscription->forceFill([
                'status' => SubscriptionStatus::Trialing,
                'is_trial' => true,
                'starts_at' => now(),
                'trial_ends_at' => $end,
                'ends_at' => $end,
                'grace_ends_at' => $end->copy()->addDays($this->graceDays()),
            ])->save();

            $this->audit->record('subscription.started', $subscription, ['plan' => $plan->code, 'trial' => true, 'ends_at' => $end->toIso8601String()], tenantId: $tenant->id, actor: $actor);
            SubscriptionChanged::dispatch($tenant->id, $subscription->id, 'started');

            return $subscription;
        });
    }

    /**
     * Starts a paid period now (platform-created restaurant chosen "active"). The first
     * invoice is issued and due; access follows the normal grace rules if it is not paid.
     */
    public function startPaid(Tenant $tenant, SubscriptionPlan $plan, ?User $actor = null): TenantSubscription
    {
        return BillingTenant::run($this->context, $tenant->id, function () use ($tenant, $plan, $actor): TenantSubscription {
            $subscription = $this->newSubscription($tenant, $plan);
            $start = now();
            $end = $this->periodEnd($subscription, $start);
            $subscription->forceFill([
                'status' => SubscriptionStatus::Active,
                'starts_at' => $start,
                'ends_at' => $end,
                'grace_ends_at' => $end->copy()->addDays($this->graceDays()),
            ])->save();

            $this->invoices->issue($subscription, InvoiceType::Initial, $plan, (string) $subscription->price, $start, $end, actor: $actor);
            $this->audit->record('subscription.started', $subscription, ['plan' => $plan->code, 'trial' => false, 'ends_at' => $end->toIso8601String()], tenantId: $tenant->id, actor: $actor);
            SubscriptionChanged::dispatch($tenant->id, $subscription->id, 'started');

            return $subscription;
        });
    }

    // ---------------------------------------------------------------- owner actions

    /**
     * The owner chooses another plan (ADR-0014 decisions 7–8):
     * - same plan while a downgrade is scheduled: the downgrade is withdrawn;
     * - unpaid trial or restricted: switch now (restricted also gets a fresh renewal invoice);
     * - higher price: upgrade invoice with a credit for unused paid days; switches when paid;
     * - otherwise: downgrade scheduled for the end of the current period.
     */
    public function changePlan(Tenant $tenant, SubscriptionPlan $plan, User $actor): PlanChangeResult
    {
        return BillingTenant::run($this->context, $tenant->id, function () use ($tenant, $plan, $actor): PlanChangeResult {
            $subscription = $this->lock($tenant);
            $status = $this->effectiveStatus($subscription);

            if ($plan->id === $subscription->plan_id) {
                if ($subscription->pending_plan_id === null) {
                    throw new BillingRuleViolation(__('This is already your plan.'));
                }
                $this->clearPending($subscription);
                $subscription->save();
                $this->replaceOpenInvoiceIfRenewal($subscription, $actor);
                $this->recordChange($subscription, 'subscription.downgrade_withdrawn', ['plan' => $plan->code], $actor);

                return new PlanChangeResult(PlanChangeResult::UNSCHEDULED);
            }

            if (! $plan->isAvailable()) {
                throw new BillingRuleViolation(__('This plan is not available.'));
            }
            $price = $this->priceOf($plan, $subscription);

            if ($subscription->is_trial && $status === SubscriptionStatus::Trialing) {
                $this->switchNow($subscription, $plan, $price);
                $subscription->save();
                $this->replaceOpenInvoiceIfRenewal($subscription, $actor);
                $this->recordChange($subscription, 'subscription.plan_changed', ['plan' => $plan->code, 'during' => 'trial'], $actor);

                return new PlanChangeResult(PlanChangeResult::SWITCHED);
            }

            if ($status === SubscriptionStatus::Restricted) {
                $this->switchNow($subscription, $plan, $price);
                $subscription->save();
                $this->voidOpenUnpaid($subscription, $actor);
                $invoice = $this->issueRenewal($subscription, $actor);
                $this->recordChange($subscription, 'subscription.plan_changed', ['plan' => $plan->code, 'during' => 'restricted'], $actor);

                return new PlanChangeResult(PlanChangeResult::SWITCHED, $invoice);
            }

            if (Money::compare($price, (string) $subscription->price) > 0) {
                $this->voidOpenUnpaid($subscription, $actor);
                $start = now();
                $adjustments = [];
                $credit = $this->unusedCredit($subscription, $status);
                if (Money::compare($credit, '0.00') > 0) {
                    $adjustments[] = [
                        'description' => __('Credit for unused days of the :plan plan', ['plan' => $subscription->plan->name]),
                        'amount' => Money::subtract('0.00', $credit),
                    ];
                }
                $invoice = $this->invoices->issue($subscription, InvoiceType::Upgrade, $plan, $price, $start, $this->periodEnd($subscription, $start), $adjustments, $actor);
                $this->recordChange($subscription, 'subscription.upgrade_requested', ['plan' => $plan->code, 'invoice' => $invoice->invoice_number], $actor);

                return new PlanChangeResult(PlanChangeResult::INVOICED, $invoice);
            }

            $subscription->forceFill(['pending_plan_id' => $plan->id, 'pending_plan_starts_at' => $subscription->ends_at])->save();
            $subscription->load('pendingPlan');
            $this->replaceOpenInvoiceIfRenewal($subscription, $actor);
            $this->recordChange($subscription, 'subscription.downgrade_scheduled', ['plan' => $plan->code, 'from' => $subscription->ends_at?->toIso8601String()], $actor);

            return new PlanChangeResult(PlanChangeResult::SCHEDULED);
        });
    }

    /** Cancel at the end of the period (no refund, no grace afterwards). */
    public function cancel(Tenant $tenant, User $actor): void
    {
        BillingTenant::run($this->context, $tenant->id, function () use ($tenant, $actor): void {
            $subscription = $this->lock($tenant);

            if ($this->effectiveStatus($subscription) === SubscriptionStatus::Restricted || $subscription->cancel_at_period_end) {
                throw new BillingRuleViolation(__('This subscription cannot be cancelled now.'));
            }

            $subscription->forceFill([
                'cancel_at_period_end' => true,
                'cancelled_at' => now(),
                'grace_ends_at' => $subscription->ends_at,
            ])->save();
            $this->voidOpenUnpaid($subscription, $actor);
            $this->recordChange($subscription, 'subscription.cancelled', ['ends_at' => $subscription->ends_at?->toIso8601String()], $actor);
        });
    }

    /** Undo a cancellation before the period ends. */
    public function resume(Tenant $tenant, User $actor): void
    {
        BillingTenant::run($this->context, $tenant->id, function () use ($tenant, $actor): void {
            $subscription = $this->lock($tenant);

            if (! $subscription->cancel_at_period_end || $this->effectiveStatus($subscription) === SubscriptionStatus::Restricted) {
                throw new BillingRuleViolation(__('This subscription cannot be resumed. Renew it instead.'));
            }

            $subscription->forceFill([
                'cancel_at_period_end' => false,
                'cancelled_at' => null,
                'grace_ends_at' => $subscription->ends_at?->copy()->addDays($this->graceDays()),
            ])->save();
            $this->recordChange($subscription, 'subscription.resumed', [], $actor);
        });
    }

    /** The open invoice, or a new renewal invoice (owner "Renew now", recovery). */
    public function renew(Tenant $tenant, ?User $actor = null): Invoice
    {
        return BillingTenant::run($this->context, $tenant->id, function () use ($tenant, $actor): Invoice {
            $subscription = $this->lock($tenant);

            return $this->invoices->openFor($subscription) ?? $this->issueRenewal($subscription, $actor);
        });
    }

    // ---------------------------------------------------------------- platform actions

    /** Platform override: switch plan immediately, without an invoice. */
    public function platformChangePlan(TenantSubscription $subscription, SubscriptionPlan $plan, User $actor): void
    {
        BillingTenant::run($this->context, $subscription->tenant_id, function () use ($subscription, $plan, $actor): void {
            $locked = $this->lockRow($subscription);
            $this->switchNow($locked, $plan, $this->priceOf($plan, $locked));
            $locked->save();
            $this->recordChange($locked, 'subscription.plan_changed', ['plan' => $plan->code, 'by' => 'platform'], $actor);
        });
    }

    /** Platform goodwill/trial extension by whole days (1–365). */
    public function extend(TenantSubscription $subscription, int $days, User $actor): void
    {
        if ($days < 1 || $days > 365) {
            throw new BillingRuleViolation(__('Choose between 1 and 365 days.'));
        }

        BillingTenant::run($this->context, $subscription->tenant_id, function () use ($subscription, $days, $actor): void {
            $locked = $this->lockRow($subscription);
            $base = $this->effectiveStatus($locked) === SubscriptionStatus::Restricted || $locked->ends_at === null
                ? now()
                : $locked->ends_at->copy();
            $end = $base->addDays($days);

            $locked->forceFill([
                'ends_at' => $end,
                'trial_ends_at' => $locked->is_trial ? $end : $locked->trial_ends_at,
                'grace_ends_at' => $locked->cancel_at_period_end ? $end : $end->copy()->addDays($this->graceDays()),
                'restricted_at' => null,
            ]);
            $locked->status = $this->effectiveStatus($locked);
            $locked->save();
            $this->recordChange($locked, 'subscription.extended', ['days' => $days, 'ends_at' => $end->toIso8601String()], $actor);
        });
    }

    // ---------------------------------------------------------------- payment & scheduler

    /**
     * Applies a fully paid invoice. Called by PaymentService inside its transaction, with the
     * subscription row already locked.
     */
    public function applyPaidInvoice(Invoice $invoice, ?User $actor = null): void
    {
        $subscription = TenantSubscription::query()->with(['plan', 'pendingPlan'])->whereKey($invoice->subscription_id)->firstOrFail();
        $plan = SubscriptionPlan::query()->findOrFail($invoice->plan_id);
        $status = $this->effectiveStatus($subscription);
        $unitPrice = (string) $invoice->items()->orderBy('id')->value('unit_price');

        $start = match (true) {
            $invoice->type === InvoiceType::Upgrade,
            $status === SubscriptionStatus::Restricted,
            $subscription->ends_at === null => now(),
            default => $subscription->ends_at->copy(),
        };
        $end = $this->periodEnd($subscription, $start);

        if ($plan->id !== $subscription->plan_id && $start->gt(now())) {
            // Downgrade paid in advance: applies when the current period ends.
            $subscription->forceFill(['pending_plan_id' => $plan->id, 'pending_plan_starts_at' => $start]);
        } else {
            $this->switchNow($subscription, $plan, $unitPrice);
        }

        if ($start->lte(now())) {
            $subscription->starts_at = $start;
        }

        $subscription->forceFill([
            'is_trial' => false,
            'ends_at' => $end,
            'grace_ends_at' => $end->copy()->addDays($this->graceDays()),
            'cancel_at_period_end' => false,
            'cancelled_at' => null,
            'restricted_at' => null,
            'reminders_sent' => null,
        ]);
        $subscription->status = $this->effectiveStatus($subscription);
        $subscription->save();

        $invoice->forceFill(['period_starts_at' => $start, 'period_ends_at' => $end])->save();

        $this->recordChange($subscription, $invoice->type === InvoiceType::Upgrade ? 'subscription.upgraded' : 'subscription.renewed', [
            'plan' => $plan->code,
            'invoice' => $invoice->invoice_number,
            'starts_at' => $start->toIso8601String(),
            'ends_at' => $end->toIso8601String(),
        ], $actor);
    }

    /**
     * Persists the effective status and due downgrades (hourly job). Returns true when the
     * stored status changed. Dispatches SubscriptionExpired on the move to restricted.
     */
    public function sync(TenantSubscription $subscription, ?CarbonInterface $at = null): bool
    {
        $at ??= now();

        return BillingTenant::run($this->context, $subscription->tenant_id, function () use ($subscription, $at): bool {
            $locked = $this->lockRow($subscription);

            if ($locked->pending_plan_id !== null && $locked->pending_plan_starts_at !== null && $at->gte($locked->pending_plan_starts_at)) {
                $pending = $locked->pendingPlan;
                $this->switchNow($locked, $pending, $this->priceOf($pending, $locked));
                $locked->save();
                $this->audit->record('subscription.downgraded', $locked, ['plan' => $pending->code], tenantId: $locked->tenant_id, actorType: 'system');
            }

            $status = $this->effectiveStatus($locked, $at);
            if ($status === $locked->status) {
                return false;
            }

            $from = $locked->status;
            $locked->status = $status;
            if ($status === SubscriptionStatus::Restricted) {
                $locked->restricted_at = Carbon::instance($at);
            }
            $locked->save();

            $this->audit->record('subscription.status_changed', $locked, ['from' => $from->value, 'to' => $status->value], tenantId: $locked->tenant_id, actorType: 'system');
            if ($status === SubscriptionStatus::Restricted) {
                SubscriptionExpired::dispatch($locked->tenant_id, $locked->id, $locked->cancel_at_period_end);
            }

            return true;
        });
    }

    /**
     * Issues the renewal invoice when the period end is near (or already passed) and none
     * is open. Cancelled subscriptions are not renewed automatically.
     */
    public function issueRenewalIfDue(TenantSubscription $subscription, ?CarbonInterface $at = null): ?Invoice
    {
        $at ??= now();

        return BillingTenant::run($this->context, $subscription->tenant_id, function () use ($subscription, $at): ?Invoice {
            $locked = $this->lockRow($subscription);

            if ($locked->cancel_at_period_end || $locked->ends_at === null
                || $at->lt($locked->ends_at->copy()->subDays((int) config('billing.renewal_invoice_days', 7)))
                || $this->invoices->openFor($locked) !== null) {
                return null;
            }

            return $this->issueRenewal($locked, null);
        });
    }

    // ---------------------------------------------------------------- helpers

    private function newSubscription(Tenant $tenant, SubscriptionPlan $plan): TenantSubscription
    {
        if (! $plan->isAvailable()) {
            throw new BillingRuleViolation(__('This plan is not available.'));
        }

        if (TenantSubscription::query()->where('tenant_id', $tenant->id)->exists()) {
            throw new BillingRuleViolation(__('This restaurant already has a subscription.'));
        }

        $subscription = new TenantSubscription;
        $subscription->forceFill([
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'currency' => (string) config('billing.currency', 'TZS'),
        ]);
        $subscription->price = $this->priceOf($plan, $subscription);
        $subscription->setRelation('plan', $plan);

        return $subscription;
    }

    private function issueRenewal(TenantSubscription $subscription, ?User $actor): Invoice
    {
        $plan = $subscription->pendingPlan ?? $subscription->plan;
        $start = $this->effectiveStatus($subscription) === SubscriptionStatus::Restricted || $subscription->ends_at === null
            ? now()
            : $subscription->ends_at->copy();

        return $this->invoices->issue($subscription, InvoiceType::Renewal, $plan, $this->priceOf($plan, $subscription), $start, $this->periodEnd($subscription, $start), actor: $actor);
    }

    /** After a plan choice, an unpaid renewal invoice is re-issued for the right plan. */
    private function replaceOpenInvoiceIfRenewal(TenantSubscription $subscription, ?User $actor): void
    {
        $open = $this->invoices->openFor($subscription);

        if ($open !== null && $open->type === InvoiceType::Renewal && Money::compare((string) $open->amount_paid, '0.00') === 0) {
            $this->invoices->void($open, __('Replaced after a plan change.'), $actor);
            $this->issueRenewal($subscription->refresh()->load(['plan', 'pendingPlan']), $actor);
        }
    }

    private function voidOpenUnpaid(TenantSubscription $subscription, ?User $actor): void
    {
        $open = $this->invoices->openFor($subscription);

        if ($open === null) {
            return;
        }

        if (Money::compare((string) $open->amount_paid, '0.00') > 0) {
            throw new BillingRuleViolation(__('An invoice is partly paid. Finish paying it before changing the plan.'));
        }

        $this->invoices->void($open, __('Replaced after a plan change.'), $actor);
    }

    /**
     * Credit for the unused part of the period covered by the last paid invoice, in whole
     * currency units (rounded down). Free trial days earn no credit.
     */
    private function unusedCredit(TenantSubscription $subscription, SubscriptionStatus $status): string
    {
        if ($subscription->is_trial || $status !== SubscriptionStatus::Active || $subscription->ends_at === null) {
            return '0.00';
        }

        $paid = Invoice::query()->where('subscription_id', $subscription->id)
            ->where('status', InvoiceStatus::Paid->value)
            ->where('period_ends_at', $subscription->ends_at)
            ->latest('id')->first();

        if ($paid === null || $paid->period_starts_at === null) {
            return '0.00';
        }

        $total = $paid->period_ends_at->getTimestamp() - $paid->period_starts_at->getTimestamp();
        $remaining = $paid->period_ends_at->getTimestamp() - max(now()->getTimestamp(), $paid->period_starts_at->getTimestamp());
        $base = Money::subtract((string) $paid->total, (string) $paid->tax);

        return Money::proRataWhole(Money::compare($base, '0.00') > 0 ? $base : '0.00', max(0, $remaining), max(1, $total));
    }

    private function switchNow(TenantSubscription $subscription, SubscriptionPlan $plan, string $price): void
    {
        $subscription->forceFill(['plan_id' => $plan->id, 'price' => $price]);
        $subscription->setRelation('plan', $plan);
        $this->clearPending($subscription);
    }

    private function clearPending(TenantSubscription $subscription): void
    {
        $subscription->forceFill(['pending_plan_id' => null, 'pending_plan_starts_at' => null]);
        $subscription->setRelation('pendingPlan', null);
    }

    private function priceOf(SubscriptionPlan $plan, TenantSubscription $subscription): string
    {
        $plan->loadMissing('prices');
        $price = $plan->priceFor($subscription->billing_cycle, $subscription->currency);

        if ($price === null) {
            throw new BillingRuleViolation(__('This plan has no price for your billing cycle.'));
        }

        return (string) $price->price;
    }

    private function periodEnd(TenantSubscription $subscription, CarbonInterface $start): Carbon
    {
        return Carbon::instance($start)->copy()->addMonthsNoOverflow($subscription->billing_cycle->months());
    }

    private function graceDays(): int
    {
        return max(0, (int) config('billing.grace_days', 7));
    }

    private function lock(Tenant $tenant): TenantSubscription
    {
        return TenantSubscription::query()->with(['plan', 'pendingPlan'])->where('tenant_id', $tenant->id)->lockForUpdate()->first()
            ?? throw new BillingRuleViolation(__('This restaurant has no subscription yet. Contact MezaPlus support.'));
    }

    private function lockRow(TenantSubscription $subscription): TenantSubscription
    {
        return TenantSubscription::query()->with(['plan', 'pendingPlan'])->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
    }

    private function recordChange(TenantSubscription $subscription, string $action, array $metadata, ?User $actor): void
    {
        $this->audit->record($action, $subscription, $metadata, tenantId: $subscription->tenant_id, actor: $actor);
        SubscriptionChanged::dispatch($subscription->tenant_id, $subscription->id, $action);
    }
}
