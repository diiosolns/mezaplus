<?php

namespace App\Livewire\Tenant\Campaign;

use App\Enums\Campaign\CampaignAudience;
use App\Enums\Campaign\CampaignStatus;
use App\Enums\Campaign\OfferType;
use App\Enums\Campaign\RewardType;
use App\Enums\Campaign\RuleType;
use App\Enums\Menu\CategoryStatus;
use App\Enums\Menu\MenuItemStatus;
use App\Enums\Tenancy\BranchStatus;
use App\Exceptions\Campaign\CampaignRuleViolation;
use App\Livewire\Concerns\TenantAware;
use App\Models\Campaign\Campaign;
use App\Models\Menu\MenuCategory;
use App\Models\Menu\MenuItem;
use App\Models\Tenancy\Branch;
use App\Services\Campaign\CampaignService;
use App\Services\Campaign\ReviewWording;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * SRS §10.3 CampaignBuilder (ADR-0018 §1–3, §15): offer type, reward, rules, dates, weekday
 * hours, branches, items and categories, quota, voucher validity, stacking and terms. Saves a
 * draft (or the published campaign) through CampaignService, which validates everything again.
 * Personal offers (welcome, returning, birthday, exclusive) and per-customer limits make the
 * offer verified-only (ADR-0019 §13–14); loyalty offers are visible but cannot be chosen yet. Once vouchers
 * exist, the locked settings are shown read-only. Wording that asks for reviews or ratings is
 * flagged as you type.
 */
class CampaignBuilder extends Component
{
    use TenantAware;

    #[Locked]
    public ?string $campaignPublicId = null;

    #[Locked]
    public bool $locked = false;

    #[Locked]
    public string $status = 'draft';

    public string $name = '';

    public string $title = '';

    public string $description = '';

    public string $terms = '';

    public string $offer_type = 'standard';

    public string $audience = 'anyone';

    public string $per_customer_limit = '';

    public string $reward_type = 'percentage';

    public string $discount_value = '';

    public string $max_discount_amount = '';

    public string $reward_item = '';

    public string $min_spend = '';

    public string $min_eligible_quantity = '';

    public string $starts_at = '';

    public string $ends_at = '';

    /** @var list<string> */
    public array $branches = [];

    /** @var list<string> */
    public array $items = [];

    /** @var list<string> */
    public array $categories = [];

    /** @var list<array{day: int|string, starts_at: string, ends_at: string}> */
    public array $schedules = [];

    public string $max_claims = '100';

    public string $max_redemptions = '';

    public string $voucher_validity_minutes = '1440';

    public string $priority = '0';

    public bool $is_stackable = false;

    public string $itemSearch = '';

    public function mount(?Campaign $campaign = null): void
    {
        $timezone = app(TenantContext::class)->tenantOrFail('campaign builder')->timezone;

        if ($campaign === null) {
            Gate::authorize('create', Campaign::class);
            $this->branches = Branch::query()->where('status', BranchStatus::Active->value)->orderBy('name')->pluck('public_id')->all();
            $this->ends_at = now()->setTimezone($timezone)->addDays(14)->setTime(22, 0)->format('Y-m-d\TH:i');

            return;
        }

        Gate::authorize('update', $campaign);
        $campaign->load(['reward.rewardItem', 'rules', 'schedules', 'limits', 'branches', 'menuItems', 'categories']);
        $this->campaignPublicId = $campaign->public_id;
        $this->status = $campaign->status->value;
        $this->locked = $campaign->status !== CampaignStatus::Draft && (($campaign->limits?->claimed_count ?? 0) > 0 || $campaign->coupons()->exists());
        $this->name = $campaign->name;
        $this->title = $campaign->title;
        $this->description = (string) $campaign->description;
        $this->terms = (string) $campaign->terms;
        $this->offer_type = $campaign->offer_type->value;
        $this->audience = $campaign->audience->value;
        $this->per_customer_limit = (string) $campaign->limits?->per_customer_limit;
        $this->reward_type = $campaign->reward?->reward_type->value ?? 'percentage';
        $this->discount_value = (string) $campaign->reward?->discount_value;
        $this->max_discount_amount = (string) $campaign->reward?->max_discount_amount;
        $this->reward_item = (string) $campaign->reward?->rewardItem?->public_id;
        $this->min_spend = (string) $campaign->rule(RuleType::MinSpend->value);
        $this->min_eligible_quantity = (string) $campaign->rule(RuleType::MinEligibleQuantity->value);
        $this->starts_at = $campaign->starts_at?->setTimezone($timezone)->format('Y-m-d\TH:i') ?? '';
        $this->ends_at = $campaign->ends_at?->setTimezone($timezone)->format('Y-m-d\TH:i') ?? '';
        $this->branches = $campaign->branches->pluck('public_id')->all();
        $this->items = $campaign->menuItems->pluck('public_id')->all();
        $this->categories = $campaign->categories->pluck('public_id')->all();
        $this->schedules = $campaign->schedules->map(fn ($s): array => ['day' => $s->day_of_week, 'starts_at' => substr($s->starts_at, 0, 5), 'ends_at' => substr($s->ends_at, 0, 5)])->all();
        $this->max_claims = (string) $campaign->limits?->max_claims;
        $this->max_redemptions = (string) $campaign->limits?->max_redemptions;
        $this->voucher_validity_minutes = (string) $campaign->voucher_validity_minutes;
        $this->priority = (string) $campaign->priority;
        $this->is_stackable = $campaign->is_stackable;
    }

    public function addWindow(): void
    {
        if (! $this->locked && count($this->schedules) < 21) {
            $this->schedules[] = ['day' => 5, 'starts_at' => '17:00', 'ends_at' => '19:00'];
        }
    }

    public function removeWindow(int $index): void
    {
        if (! $this->locked) {
            unset($this->schedules[$index]);
            $this->schedules = array_values($this->schedules);
        }
    }

    public function save(CampaignService $campaigns): mixed
    {
        $tenant = app(TenantContext::class)->tenantOrFail('save campaign');
        $this->resetErrorBag();
        $data = [
            'name' => $this->name, 'title' => $this->title, 'description' => $this->description, 'terms' => $this->terms,
            'offer_type' => $this->offer_type, 'audience' => $this->audience,
            'per_customer_limit' => $this->per_customer_limit,
            'reward_type' => $this->reward_type, 'discount_value' => $this->discount_value,
            'max_discount_amount' => $this->max_discount_amount, 'reward_item' => $this->reward_item,
            'min_spend' => $this->min_spend, 'min_eligible_quantity' => $this->min_eligible_quantity,
            'starts_at' => $this->starts_at, 'ends_at' => $this->ends_at,
            'branches' => $this->branches, 'items' => $this->items, 'categories' => $this->categories,
            'schedules' => $this->schedules, 'max_claims' => $this->max_claims, 'max_redemptions' => $this->max_redemptions,
            'voucher_validity_minutes' => $this->voucher_validity_minutes, 'priority' => $this->priority,
            'is_stackable' => $this->is_stackable,
        ];

        try {
            if ($this->campaignPublicId === null) {
                Gate::authorize('create', Campaign::class);
                $campaign = $campaigns->create($data, auth()->user());
                session()->flash('status', __('Draft saved. Check it and publish when ready.'));
            } else {
                $campaign = Campaign::query()->where('public_id', $this->campaignPublicId)->firstOrFail();
                Gate::authorize('update', $campaign);
                $campaign = $campaigns->update($campaign, $data, auth()->user());
                session()->flash('status', __('Campaign saved.'));
            }
        } catch (CampaignRuleViolation $e) {
            $this->addError($e->field ?? 'name', $e->getMessage());

            return null;
        }

        return $this->redirectRoute('tenant.campaigns.show', ['tenant' => $tenant, 'campaign' => $campaign], navigate: false);
    }

    public function render(): View
    {
        $search = mb_substr(trim($this->itemSearch), 0, 60);
        $items = MenuItem::query()->where('status', MenuItemStatus::Active->value)
            ->when($search !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('name')->limit(60)->get(['id', 'public_id', 'name', 'base_price']);
        $selectedItems = MenuItem::query()->whereIn('public_id', array_merge($this->items, [$this->reward_item]))->orderBy('name')->get(['id', 'public_id', 'name', 'base_price']);
        $categories = MenuCategory::query()->where('menu_categories.status', CategoryStatus::Active->value)
            ->join('menus', 'menus.id', '=', 'menu_categories.menu_id')
            ->orderBy('menus.name')->orderBy('menu_categories.name')
            ->get(['menu_categories.public_id', 'menu_categories.name', DB::raw('menus.name as menu_name')]);

        return view('livewire.tenant.campaign.campaign-builder', [
            'offerTypes' => OfferType::cases(),
            'audiences' => CampaignAudience::cases(),
            'personal' => OfferType::tryFrom($this->offer_type)?->isPersonal() ?? false,
            'oncePerCustomer' => OfferType::tryFrom($this->offer_type)?->isOncePerCustomer() ?? false,
            'rewardTypes' => RewardType::cases(),
            'branchOptions' => Branch::query()->where('status', BranchStatus::Active->value)->orderBy('name')->get(),
            'itemOptions' => $selectedItems->concat($items)->unique('public_id')->values(),
            'categoryOptions' => $categories,
            'reviewWord' => ReviewWording::found($this->title, $this->description, $this->terms),
            'days' => [1 => __('Monday'), 2 => __('Tuesday'), 3 => __('Wednesday'), 4 => __('Thursday'), 5 => __('Friday'), 6 => __('Saturday'), 7 => __('Sunday')],
            'timezone' => app(TenantContext::class)->tenantOrFail('campaign builder')->timezone,
        ]);
    }
}
