<?php

namespace Tests\Feature\Billing;

use App\Models\Billing\SubscriptionPlan;
use App\Models\Billing\TenantSubscription;
use App\Models\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** Plan choice at registration (self-service and platform-created), ADR-0014 decision 1. */
class OnboardingPlanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seedAccessCatalog();
        RateLimiter::clear('registration');
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'owner_name' => 'Asha Mushi', 'owner_email' => 'asha@example.com', 'password' => 'Restaurant2026',
            'password_confirmation' => 'Restaurant2026', 'restaurant_name' => 'Mama Asha Kitchen', 'slug' => 'mama-asha',
            'business_type' => 'restaurant', 'accept_terms' => '1',
        ], $overrides);
    }

    private function subscriptionFor(string $slug): TenantSubscription
    {
        return TenantSubscription::acrossTenants()->with('plan')->where('tenant_id', Tenant::query()->where('slug', $slug)->value('id'))->sole();
    }

    public function test_registration_form_lists_public_plans_and_honours_the_choice(): void
    {
        $this->get('/register')->assertOk()->assertSee('Starter')->assertSee('TZS 20,000')->assertSee('Premium');

        $this->post('/register', $this->payload(['plan' => 'starter']))->assertSessionHasNoErrors();
        $sub = $this->subscriptionFor('mama-asha');
        $this->assertSame('starter', $sub->plan->code);
        $this->assertTrue($sub->is_trial);
        $this->assertSame('starter', Tenant::query()->where('slug', 'mama-asha')->firstOrFail()->settings()->where('setting_key', 'onboarding.plan')->value('setting_value'));
    }

    public function test_hidden_archived_or_unknown_plans_and_paid_start_are_refused_for_self_service(): void
    {
        SubscriptionPlan::query()->where('code', 'premium')->update(['is_public' => false]);
        SubscriptionPlan::query()->where('code', 'starter')->update(['status' => 'archived']);

        foreach (['premium', 'starter', 'nope'] as $code) {
            $this->post('/register', $this->payload(['plan' => $code]))->assertSessionHasErrors('plan');
        }
        $this->assertSame(0, Tenant::query()->count());

        // A self-service attempt to start "paid" is ignored: it is always a trial.
        $this->post('/register', $this->payload(['plan' => 'business', 'subscription_start' => 'paid']))->assertSessionHasNoErrors();
        $this->assertTrue($this->subscriptionFor('mama-asha')->is_trial);
    }

    public function test_platform_creates_a_restaurant_on_any_active_plan_as_trial_or_paid(): void
    {
        $platform = $this->platformOwner();
        SubscriptionPlan::query()->where('code', 'premium')->update(['is_public' => false]);

        $this->actingAs($platform)->get('/platform/tenants/create')->assertOk()->assertSee('Premium')->assertSee('Start as');
        $this->actingAs($platform)->post('/platform/tenants', [
            'restaurant_name' => 'Hotel Bahari', 'slug' => 'hotel-bahari', 'business_type' => 'restaurant', 'locale' => 'en',
            'owner_email' => 'owner@bahari.example', 'owner_name' => 'Bahari Owner', 'plan' => 'premium', 'subscription_start' => 'paid',
        ])->assertSessionHasNoErrors();

        $sub = $this->subscriptionFor('hotel-bahari');
        $this->assertSame('premium', $sub->plan->code);
        $this->assertFalse($sub->is_trial);
        $this->actingAs($platform)->get('/platform/tenants/'.Tenant::query()->where('slug', 'hotel-bahari')->value('public_id'))->assertOk()->assertSee('Open subscription');
    }
}
