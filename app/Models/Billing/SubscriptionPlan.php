<?php

namespace App\Models\Billing;

use App\Enums\Billing\BillingCycle;
use App\Enums\Billing\PlanStatus;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * SRS §07.1 subscription_plans (platform reference data, not tenant-owned).
 * Edited through SubscriptionPlanBuilder only (nothing mass assignable).
 *
 * @property int $id
 * @property string $public_id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property PlanStatus $status
 * @property bool $is_public
 * @property int $trial_days
 * @property int $sort_order
 */
class SubscriptionPlan extends Model
{
    use HasPublicId;

    protected $guarded = ['*'];

    protected $attributes = [
        'description' => null,
        'status' => 'active',
        'is_public' => true,
        'trial_days' => 14,
        'sort_order' => 0,
    ];

    protected function casts(): array
    {
        return [
            'status' => PlanStatus::class,
            'is_public' => 'boolean',
            'trial_days' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** @return HasMany<SubscriptionPlanPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(SubscriptionPlanPrice::class, 'plan_id');
    }

    /** @return HasMany<PlanFeature, $this> */
    public function planFeatures(): HasMany
    {
        return $this->hasMany(PlanFeature::class, 'plan_id');
    }

    /** @param  Builder<self>  $query */
    public function scopeAvailable(Builder $query): void
    {
        $query->where('status', PlanStatus::Active->value)->orderBy('sort_order')->orderBy('id');
    }

    public function isAvailable(): bool
    {
        return $this->status === PlanStatus::Active;
    }

    /** The active price for a cycle and currency, or null when the plan cannot be bought. */
    public function priceFor(BillingCycle $cycle = BillingCycle::Monthly, ?string $currency = null): ?SubscriptionPlanPrice
    {
        $currency ??= (string) config('billing.currency');

        return $this->prices
            ->first(fn (SubscriptionPlanPrice $p) => $p->is_active && $p->billing_cycle === $cycle && $p->currency === $currency);
    }

    /**
     * Feature settings keyed by code: [enabled, limit] (limit null = unlimited).
     *
     * @return array<string, array{enabled: bool, limit: int|null}>
     */
    public function featureMap(): array
    {
        $this->loadMissing('planFeatures.feature');

        return $this->planFeatures->mapWithKeys(fn (PlanFeature $pf) => [$pf->feature->code => [
            'enabled' => $pf->is_enabled,
            'limit' => $pf->usage_limit,
        ]])->all();
    }
}
