<?php

namespace Database\Seeders;

use App\Enums\Billing\FeatureType;
use App\Models\Billing\Feature;
use App\Models\Billing\PlanFeature;
use App\Models\Billing\SubscriptionPlan;
use App\Models\Billing\SubscriptionPlanPrice;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Feature catalogue and the proposed SRS §11.3 plans (config/features.php, ADR-0014).
 * Idempotent and non-destructive: feature names/types follow the catalogue, but plans,
 * prices and plan features are only inserted when missing, so values the platform owner
 * edited are never overwritten.
 */
class BillingCatalogSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $features = [];
            foreach ((array) config('features.catalog') as $code => $definition) {
                $feature = Feature::query()->where('code', $code)->first() ?? new Feature;
                $feature->forceFill(['code' => $code, 'name' => $definition['name'], 'type' => FeatureType::from($definition['type'])])->save();
                $features[$code] = $feature;
            }

            foreach ((array) config('features.proposed_plans') as $code => $definition) {
                $plan = SubscriptionPlan::query()->where('code', $code)->first();

                if ($plan === null) {
                    $plan = new SubscriptionPlan;
                    $plan->forceFill([
                        'code' => $code,
                        'name' => $definition['name'],
                        'description' => $definition['description'] ?? null,
                        'trial_days' => (int) config('billing.trial_days', 14),
                        'sort_order' => $definition['sort_order'] ?? 0,
                    ])->save();
                }

                $hasPrice = SubscriptionPlanPrice::query()->where('plan_id', $plan->id)
                    ->where('currency', config('billing.currency'))->where('billing_cycle', 'monthly')->exists();
                if (! $hasPrice) {
                    (new SubscriptionPlanPrice)->forceFill([
                        'plan_id' => $plan->id,
                        'currency' => config('billing.currency'),
                        'billing_cycle' => 'monthly',
                        'price' => $definition['monthly_price'],
                    ])->save();
                }

                foreach ($definition['features'] as $featureCode => $value) {
                    $feature = $features[$featureCode];
                    if (PlanFeature::query()->where('plan_id', $plan->id)->where('feature_id', $feature->id)->exists()) {
                        continue;
                    }
                    (new PlanFeature)->forceFill([
                        'plan_id' => $plan->id,
                        'feature_id' => $feature->id,
                        'is_enabled' => $feature->isLimit() ? true : (bool) $value,
                        'usage_limit' => $feature->isLimit() ? $value : null,
                    ])->save();
                }
            }
        });
    }
}
