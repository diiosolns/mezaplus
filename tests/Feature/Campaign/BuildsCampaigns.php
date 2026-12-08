<?php

namespace Tests\Feature\Campaign;

use App\DTOs\Campaign\IssuedVoucher;
use App\DTOs\Tenancy\TenantRegistrationResult;
use App\Models\Billing\Feature;
use App\Models\Billing\PlanFeature;
use App\Models\Billing\TenantSubscription;
use App\Models\Campaign\Campaign;
use App\Models\Menu\MenuItem;
use App\Models\Tenancy\Branch;
use App\Services\Billing\FeatureAccessService;
use App\Services\Campaign\CampaignService;
use App\Services\Campaign\CouponIssuanceService;
use App\Services\Campaign\CouponRedemptionService;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Qr\BuildsPortal;

/** Shared set-up for the Phase 08 campaign and voucher tests (ADR-0018). */
trait BuildsCampaigns
{
    use BuildsPortal;

    /** Builder input for a simple published-ready offer (20% off at the primary branch). */
    protected function offerData(TenantRegistrationResult $r, array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Lunch deal',
            'title' => '20% off lunch',
            'description' => 'Every day this month.',
            'terms' => 'One voucher per bill.',
            'offer_type' => 'standard',
            'audience' => 'anyone',
            'reward_type' => 'percentage',
            'discount_value' => '20',
            'starts_at' => '',
            'ends_at' => now()->setTimezone($r->tenant->timezone)->addDays(10)->format('Y-m-d\TH:i'),
            'branches' => [$r->branch->public_id],
            'max_claims' => '50',
            'voucher_validity_minutes' => '1440',
        ];
    }

    protected function draft(TenantRegistrationResult $r, array $overrides = []): Campaign
    {
        $campaign = $this->inTenant($r->tenant, fn () => app(CampaignService::class)->create($this->offerData($r, $overrides), $r->owner));
        app()->forgetScopedInstances();

        return $campaign;
    }

    protected function published(TenantRegistrationResult $r, array $overrides = []): Campaign
    {
        $campaign = $this->draft($r, $overrides);
        $campaign = $this->inTenant($r->tenant, fn () => app(CampaignService::class)->publish($campaign, $r->owner));
        app()->forgetScopedInstances();

        return $campaign;
    }

    protected function claim(TenantRegistrationResult $r, Campaign $campaign, ?Branch $branch = null): IssuedVoucher
    {
        $voucher = $this->inTenant($r->tenant, fn () => app(CouponIssuanceService::class)->claim($campaign, $branch));
        app()->forgetScopedInstances();

        return $voucher;
    }

    /** @param  array<string, mixed>  $purchase */
    protected function redeem(TenantRegistrationResult $r, string $code, array $purchase = [], $user = null, ?Branch $branch = null)
    {
        $result = $this->inTenant($r->tenant, fn () => app(CouponRedemptionService::class)->redeem($code, $branch ?? $r->branch, $purchase + [
            'receipt' => 'R-'.Str::random(6),
            'amount' => '20000',
            'items' => [],
            'idempotency_key' => (string) Str::uuid(),
        ], $user ?? $r->owner));
        app()->forgetScopedInstances();

        return $result;
    }

    protected function itemId(TenantRegistrationResult $r, string $name): string
    {
        return $this->inTenant($r->tenant, fn () => MenuItem::query()->where('name', $name)->value('public_id'));
    }

    protected function setFeature(TenantRegistrationResult $r, string $code, bool $enabled, ?int $limit = null): void
    {
        $planId = TenantSubscription::acrossTenants()->where('tenant_id', $r->tenant->id)->value('plan_id');
        $featureId = Feature::query()->where('code', $code)->value('id');
        PlanFeature::query()->where('plan_id', $planId)->where('feature_id', $featureId)->update(['is_enabled' => $enabled, 'usage_limit' => $limit]);
        app()->forgetScopedInstances();
        app(FeatureAccessService::class)->forget();
    }

    protected function restrict(TenantRegistrationResult $r): void
    {
        TenantSubscription::acrossTenants()->where('tenant_id', $r->tenant->id)->update([
            'ends_at' => now()->subDays(30), 'grace_ends_at' => now()->subDay(), 'trial_ends_at' => now()->subDays(30), 'restricted_at' => now(),
        ]);
        app()->forgetScopedInstances();
    }

    /**
     * Opens the offer page like a browser and submits the claim form with the page's token
     * and nonce cookie, from this site.
     */
    protected function claimOverHttp(string $slug, Campaign $campaign, array $headers = [], array $cookies = []): TestResponse
    {
        $page = $this->withHeaders($this->phone())->withUnencryptedCookies($cookies)->get(route('customer.offers.show', ['restaurant' => $slug, 'campaign' => $campaign->public_id]));
        $page->assertOk();
        preg_match('/name="claim_token" value="([^"]+)"/', (string) $page->getContent(), $m);
        $nonce = collect($page->headers->getCookies())->first(fn ($c) => $c->getName() === config('campaigns.claim_cookie'))?->getValue()
            ?? ($cookies[config('campaigns.claim_cookie')] ?? null);

        return $this->withHeaders($headers + ['Origin' => rtrim((string) config('app.url'), '/')] + $this->phone())
            ->withUnencryptedCookies($cookies + [config('campaigns.claim_cookie') => $nonce])
            ->post(route('customer.offers.claim', ['restaurant' => $slug, 'campaign' => $campaign->public_id]), ['claim_token' => $m[1] ?? '']);
    }
}
