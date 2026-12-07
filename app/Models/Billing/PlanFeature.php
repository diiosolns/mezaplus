<?php

namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SRS §07.1 plan_features: is_enabled + usage_limit (NULL = unlimited) per plan.
 *
 * @property int $id
 * @property int $plan_id
 * @property int $feature_id
 * @property bool $is_enabled
 * @property int|null $usage_limit
 * @property-read Feature $feature
 */
class PlanFeature extends Model
{
    protected $guarded = ['*'];

    protected $attributes = ['is_enabled' => false, 'usage_limit' => null];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'usage_limit' => 'integer'];
    }

    /** @return BelongsTo<Feature, $this> */
    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class);
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }
}
