<?php

namespace App\Models\Billing;

use App\Enums\Billing\BillingCycle;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Tenancy\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * SRS §07.1 tenant_subscriptions — the restaurant's current subscription (one row per
 * tenant, ADR-0014). Written by SubscriptionService only.
 *
 * @property int $id
 * @property string $public_id
 * @property int $tenant_id
 * @property int $plan_id
 * @property SubscriptionStatus $status
 * @property bool $is_trial
 * @property BillingCycle $billing_cycle
 * @property string $currency
 * @property string $price
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $grace_ends_at
 * @property Carbon|null $cancelled_at
 * @property bool $cancel_at_period_end
 * @property int|null $pending_plan_id
 * @property Carbon|null $pending_plan_starts_at
 * @property Carbon|null $restricted_at
 * @property array<string, string>|null $reminders_sent
 * @property-read SubscriptionPlan $plan
 * @property-read SubscriptionPlan|null $pendingPlan
 * @property-read Tenant $tenant
 */
class TenantSubscription extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $guarded = ['*'];

    protected $attributes = [
        'is_trial' => false,
        'billing_cycle' => 'monthly',
        'starts_at' => null,
        'ends_at' => null,
        'trial_ends_at' => null,
        'grace_ends_at' => null,
        'cancelled_at' => null,
        'cancel_at_period_end' => false,
        'pending_plan_id' => null,
        'pending_plan_starts_at' => null,
        'restricted_at' => null,
        'reminders_sent' => null,
    ];

    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'billing_cycle' => BillingCycle::class,
            'is_trial' => 'boolean',
            'price' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'grace_ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'cancel_at_period_end' => 'boolean',
            'pending_plan_starts_at' => 'datetime',
            'restricted_at' => 'datetime',
            'reminders_sent' => 'array',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function pendingPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'pending_plan_id');
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'subscription_id');
    }
}
