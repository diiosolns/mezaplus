<?php

namespace App\Services\Restaurant;

use App\DTOs\Restaurant\PublishReadiness;
use App\DTOs\Restaurant\ReadinessItem;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Tenancy\BranchStatus;
use App\Models\Restaurant\BranchHour;
use App\Models\Restaurant\RestaurantTable;
use App\Models\Tenancy\Branch;
use App\Services\Billing\SubscriptionService;
use App\Support\TenantContext;
use Closure;

/**
 * SRS §03 onboarding: what must be in place before the restaurant's menu can be published
 * (ADR-0015). Blocking items: restaurant active, subscription not restricted, display name,
 * an active branch with opening hours, and a phone or email. Recommended: logo, cover,
 * description, tables. Phase 06 adds "menu has items" with extend(); menu publishing must
 * refuse while ready() is false.
 */
class PublishReadinessService
{
    /** @var list<Closure(): ReadinessItem> */
    private array $extra = [];

    public function __construct(
        private readonly TenantContext $context,
        private readonly RestaurantProfileService $profiles,
        private readonly SubscriptionService $subscriptions,
    ) {}

    /** @param  Closure(): ReadinessItem  $check */
    public function extend(Closure $check): void
    {
        $this->extra[] = $check;
    }

    public function check(): PublishReadiness
    {
        $tenant = $this->context->tenantOrFail('check publish readiness');
        $profile = $this->profiles->profile();
        $activeBranches = Branch::query()->where('status', BranchStatus::Active->value)->pluck('id');
        $withHours = BranchHour::query()->whereIn('branch_id', $activeBranches)->distinct()->pluck('branch_id');
        $settings = route('tenant.settings.edit', $tenant);
        $branding = route('tenant.branding.edit', $tenant);
        $branchesUrl = route('tenant.branches.index', $tenant);

        $items = [
            new ReadinessItem('approved', __('Restaurant approved by MezaPlus'), $tenant->isActive(), true, $tenant->isActive() ? null : __('MezaPlus reviews new restaurants before they go live.')),
            new ReadinessItem('subscription', __('Subscription active'), $this->subscriptions->statusOf($tenant) !== SubscriptionStatus::Restricted, true, null, route('tenant.subscription.show', $tenant)),
            new ReadinessItem('profile', __('Restaurant name for customers'), trim($profile->display_name) !== '', true, null, $settings),
            new ReadinessItem('contact', __('Phone number or email for customers'), $profile->phone !== null || $profile->email !== null, true, null, $settings),
            new ReadinessItem('hours', __('Opening hours for an active branch'), $withHours->isNotEmpty(), true, $withHours->isEmpty() ? __('Open a branch and set its opening hours.') : null, $branchesUrl),
            new ReadinessItem('logo', __('Logo'), $profile->logo_media_id !== null, false, null, $branding),
            new ReadinessItem('cover', __('Cover image'), $profile->cover_media_id !== null, false, null, $branding),
            new ReadinessItem('description', __('Short description'), $profile->description !== null, false, null, $settings),
            new ReadinessItem('tables', __('Tables (for table QR codes)'), RestaurantTable::query()->exists(), false, null, $branchesUrl),
        ];

        foreach ($this->extra as $check) {
            $items[] = $check();
        }

        return new PublishReadiness($items);
    }
}
