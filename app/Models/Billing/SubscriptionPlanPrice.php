<?php

namespace App\Models\Billing;

use App\Enums\Billing\BillingCycle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SRS §07.1 subscription_plan_prices. DECIMAL(18,2) kept as a string (never float).
 *
 * @property int $id
 * @property int $plan_id
 * @property string $currency
 * @property BillingCycle $billing_cycle
 * @property string $price
 * @property bool $is_active
 */
class SubscriptionPlanPrice extends Model
{
    protected $guarded = ['*'];

    protected $attributes = ['billing_cycle' => 'monthly', 'is_active' => true];

    protected function casts(): array
    {
        return [
            'billing_cycle' => BillingCycle::class,
            'price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }
}
