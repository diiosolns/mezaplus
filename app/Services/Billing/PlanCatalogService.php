<?php

namespace App\Services\Billing;

use App\Enums\Billing\PlanStatus;
use App\Exceptions\Billing\BillingRuleViolation;
use App\Models\Billing\Feature;
use App\Models\Billing\PlanFeature;
use App\Models\Billing\SubscriptionPlan;
use App\Models\Billing\SubscriptionPlanPrice;
use App\Models\User;
use App\Services\Audit\AuditService;
use Illuminate\Support\Facades\DB;

/**
 * Platform plan management (SRS §09.1 platform.plans.*, ADR-0014 decision 10).
 *
 * Price edits apply to FUTURE invoices only: issued invoices keep their snapshot and a
 * running subscription keeps its price until its next invoice. Feature and limit edits
 * apply to every subscriber immediately (the UI warns). Plans are archived, never deleted,
 * so history and subscribers stay intact.
 */
class PlanCatalogService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * @param  array{code: string, name: string, description: ?string, status: string, is_public: bool, trial_days: int, sort_order: int, monthly_price: string, features: array<string, bool|int|null>}  $data
     */
    public function save(?SubscriptionPlan $plan, array $data, User $actor): SubscriptionPlan
    {
        return DB::transaction(function () use ($plan, $data, $actor): SubscriptionPlan {
            $creating = $plan === null;
            $plan = $creating ? new SubscriptionPlan : SubscriptionPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();

            if ($creating && SubscriptionPlan::query()->where('code', $data['code'])->exists()) {
                throw new BillingRuleViolation(__('A plan with this code already exists.'));
            }

            $before = $creating ? [] : $this->snapshot($plan);

            $plan->forceFill([
                'name' => $data['name'],
                'description' => $data['description'],
                'status' => PlanStatus::from($data['status']),
                'is_public' => $data['is_public'],
                'trial_days' => $data['trial_days'],
                'sort_order' => $data['sort_order'],
            ]);
            if ($creating) {
                $plan->code = $data['code']; // the code is permanent (invoices and config refer to it)
            }
            $plan->save();

            $price = SubscriptionPlanPrice::query()->where('plan_id', $plan->id)
                ->where('currency', config('billing.currency'))->where('billing_cycle', 'monthly')->lockForUpdate()->first()
                ?? (new SubscriptionPlanPrice)->forceFill(['plan_id' => $plan->id, 'currency' => config('billing.currency'), 'billing_cycle' => 'monthly']);
            $price->forceFill(['price' => $data['monthly_price'], 'is_active' => true])->save();

            $features = Feature::query()->get()->keyBy('code');
            foreach ($data['features'] as $code => $value) {
                $feature = $features[$code] ?? throw new BillingRuleViolation(__('Unknown feature.'));
                $row = PlanFeature::query()->where('plan_id', $plan->id)->where('feature_id', $feature->id)->first()
                    ?? (new PlanFeature)->forceFill(['plan_id' => $plan->id, 'feature_id' => $feature->id]);
                $row->forceFill($feature->isLimit()
                    ? ['is_enabled' => true, 'usage_limit' => $value === null ? null : max(0, (int) $value)]
                    : ['is_enabled' => (bool) $value, 'usage_limit' => null])->save();
            }

            $plan->unsetRelation('prices')->unsetRelation('planFeatures');
            $after = $this->snapshot($plan);
            $this->audit->record($creating ? 'plan.created' : 'plan.updated', $plan, [
                'code' => $plan->code,
                'changed' => $creating ? $after : array_keys(array_filter($after, fn ($v, $k) => ($before[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH)),
            ], actor: $actor);

            return $plan;
        });
    }

    /** Subscribers on (or moving to) the plan — shown before saving limit changes. */
    public function subscriberCount(SubscriptionPlan $plan): int
    {
        return DB::table('tenant_subscriptions')
            ->where(fn ($q) => $q->where('plan_id', $plan->id)->orWhere('pending_plan_id', $plan->id))
            ->count();
    }

    /** @return array<string, mixed> */
    private function snapshot(SubscriptionPlan $plan): array
    {
        $plan->load(['prices', 'planFeatures.feature']);

        return [
            'name' => $plan->name,
            'description' => $plan->description,
            'status' => $plan->status->value,
            'is_public' => (bool) $plan->is_public,
            'trial_days' => (int) $plan->trial_days,
            'sort_order' => (int) $plan->sort_order,
            'monthly_price' => (string) $plan->priceFor()?->price,
            'features' => json_encode($plan->featureMap()),
        ];
    }
}
