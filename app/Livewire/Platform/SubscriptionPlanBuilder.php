<?php

namespace App\Livewire\Platform;

use App\Enums\Billing\PlanStatus;
use App\Exceptions\Billing\BillingRuleViolation;
use App\Models\Billing\Feature;
use App\Models\Billing\SubscriptionPlan;
use App\Models\User;
use App\Services\Billing\PlanCatalogService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * SRS §10.3 SubscriptionPlanBuilder: the platform owner creates/edits a plan — name,
 * monthly price (TZS), trial days, visibility, and every SRS §11.3 feature (on/off or a
 * limit; empty limit = unlimited). Read-only for platform.plans.view; saving needs
 * platform.plans.manage, re-checked on every action.
 */
class SubscriptionPlanBuilder extends Component
{
    #[Locked]
    public ?int $planId = null;

    public string $code = '';

    public string $name = '';

    public string $description = '';

    public string $status = 'active';

    public bool $isPublic = true;

    public int|string $trialDays = 14;

    public int|string $sortOrder = 0;

    public string $monthlyPrice = '';

    /**
     * Keyed by field key (feature code with dots as "__": Livewire paths use dots).
     *
     * @var array<string, bool>
     */
    public array $toggles = [];

    /** @var array<string, string> limit as text; '' = unlimited (keyed like) */
    public array $limits = [];

    public static function fieldKey(string $code): string
    {
        return str_replace('.', '__', $code);
    }

    public function mount(?SubscriptionPlan $plan = null): void
    {
        $this->authorize('platform.plans.view');
        $this->trialDays = (int) config('billing.trial_days', 14);

        foreach ($this->catalog() as $feature) {
            $feature->isLimit() ? $this->limits[self::fieldKey($feature->code)] = '0' : $this->toggles[self::fieldKey($feature->code)] = false;
        }

        if ($plan?->exists) {
            $this->planId = $plan->id;
            $this->code = $plan->code;
            $this->name = $plan->name;
            $this->description = (string) $plan->description;
            $this->status = $plan->status->value;
            $this->isPublic = (bool) $plan->is_public;
            $this->trialDays = (int) $plan->trial_days;
            $this->sortOrder = (int) $plan->sort_order;
            $this->monthlyPrice = (string) $plan->load('prices')->priceFor()?->price;

            foreach ($plan->featureMap() as $code => $f) {
                $key = self::fieldKey($code);
                if (array_key_exists($key, $this->limits)) {
                    $this->limits[$key] = $f['limit'] === null ? '' : (string) $f['limit'];
                } elseif (array_key_exists($key, $this->toggles)) {
                    $this->toggles[$key] = (bool) $f['enabled'];
                }
            }
        }
    }

    public function save(PlanCatalogService $plans)
    {
        $this->authorize('platform.plans.manage');

        $rules = [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::enum(PlanStatus::class)],
            'isPublic' => ['boolean'],
            'trialDays' => ['required', 'integer', 'min:0', 'max:90'],
            'sortOrder' => ['required', 'integer', 'min:0', 'max:1000'],
            'monthlyPrice' => ['required', 'numeric', 'min:0', 'max:999999999', 'decimal:0,2'],
            'toggles.*' => ['boolean'],
            'limits.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ];
        if ($this->planId === null) {
            $rules['code'] = ['required', 'string', 'min:2', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('subscription_plans', 'code')];
        }
        $this->validate($rules, ['code.regex' => __('Use lowercase letters, numbers and underscores, starting with a letter.')]);

        /** @var User $actor */
        $actor = Auth::user();
        $features = [];
        foreach ($this->catalog() as $feature) {
            $key = self::fieldKey($feature->code);
            $features[$feature->code] = $feature->isLimit()
                ? ((string) ($this->limits[$key] ?? '') === '' ? null : (int) $this->limits[$key])
                : (bool) ($this->toggles[$key] ?? false);
        }

        try {
            $plan = $plans->save($this->planId ? SubscriptionPlan::query()->findOrFail($this->planId) : null, [
                'code' => $this->code,
                'name' => trim($this->name),
                'description' => trim($this->description) !== '' ? trim($this->description) : null,
                'status' => $this->status,
                'is_public' => $this->isPublic,
                'trial_days' => (int) $this->trialDays,
                'sort_order' => (int) $this->sortOrder,
                'monthly_price' => number_format((float) $this->monthlyPrice, 2, '.', ''),
                'features' => $features,
            ], $actor);
        } catch (BillingRuleViolation $e) {
            $this->addError('code', $e->getMessage());

            return null;
        }

        session()->flash('status', $this->planId ? __('Plan saved.') : __('Plan created.'));

        return $this->redirectRoute('platform.plans.edit', ['plan' => $plan->public_id]);
    }

    public function render(PlanCatalogService $plans): View
    {
        return view('livewire.platform.subscription-plan-builder', [
            'catalog' => $this->catalog(),
            'statuses' => PlanStatus::cases(),
            'canManage' => Auth::user()?->can('platform.plans.manage') ?? false,
            'subscribers' => $this->planId ? $plans->subscriberCount(SubscriptionPlan::query()->findOrFail($this->planId)) : 0,
        ]);
    }

    /** @return Collection<int, Feature> */
    private function catalog()
    {
        $order = array_keys((array) config('features.catalog'));

        return Feature::query()->get()->sortBy(fn (Feature $f) => array_search($f->code, $order, true) === false ? PHP_INT_MAX : array_search($f->code, $order, true))->values();
    }
}
