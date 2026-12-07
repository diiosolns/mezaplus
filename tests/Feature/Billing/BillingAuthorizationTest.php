<?php

namespace Tests\Feature\Billing;

use App\Livewire\Platform\SubscriptionPlanBuilder;
use App\Models\Billing\Payment;
use App\Models\Billing\SubscriptionPlan;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Billing\PaymentService;
use App\Services\Billing\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Who may see and change billing: restaurant subscription.view / subscription.manage
 * (owner-only), platform plans.view/manage and billing.view/manage per platform role, and no
 * cross-restaurant access to invoices.
 */
class BillingAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $r = $this->registerTenant(['slug' => 'auth-bill']);
        $this->tenant = $r->tenant;
        $this->owner = $r->owner;
    }

    public function test_restaurant_staff_without_billing_permission_are_refused(): void
    {
        $invoice = app(SubscriptionService::class)->renew($this->tenant, $this->owner);

        foreach (['manager', 'waiter', 'cashier', 'read_only'] as $role) {
            $user = $this->addMember($this->tenant, $role)->user;
            $this->actingAs($user)->get($this->tenantUrl($this->tenant, 'subscription'))->assertForbidden();
            $this->actingAs($user)->get($this->tenantUrl($this->tenant, "subscription/invoices/{$invoice->public_id}"))->assertForbidden();
            $this->actingAs($user)->post($this->tenantUrl($this->tenant, "subscription/invoices/{$invoice->public_id}/payments"), [
                'amount' => '1', 'method' => 'cash', 'reference' => 'X-'.$role, 'idempotency_key' => (string) Str::ulid(),
            ])->assertForbidden();
            $this->actingAs($user)->post($this->tenantUrl($this->tenant, 'subscription/renew'))->assertForbidden();
            $this->actingAs($user)->post($this->tenantUrl($this->tenant, 'subscription/cancel'), ['confirm_slug' => 'auth-bill'])->assertForbidden();
        }

        $this->assertSame(0, Payment::acrossTenants()->count());
        $this->assertFalse(app(SubscriptionService::class)->current($this->tenant)->cancel_at_period_end);
    }

    public function test_owner_sees_the_subscription_page_and_navigation(): void
    {
        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, 'subscription'))
            ->assertOk()->assertSee('Business')->assertSee('Trial')->assertSee('Choose Premium')->assertSee('Cancel subscription');
        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, 'dashboard'))->assertSee($this->tenantUrl($this->tenant, 'subscription'));

        $manager = $this->addMember($this->tenant, 'manager')->user;
        $this->actingAs($manager)->get($this->tenantUrl($this->tenant, 'dashboard'))->assertDontSee($this->tenantUrl($this->tenant, 'subscription'));
    }

    public function test_invoices_of_another_restaurant_are_not_found(): void
    {
        $other = $this->registerTenant(['slug' => 'other-bill']);
        $foreign = app(SubscriptionService::class)->renew($other->tenant, $other->owner);

        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, "subscription/invoices/{$foreign->public_id}"))->assertNotFound();
        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, "subscription/invoices/{$foreign->public_id}/payments"), [
            'amount' => '1', 'method' => 'cash', 'reference' => 'FOREIGN', 'idempotency_key' => (string) Str::ulid(),
        ])->assertNotFound();
        $this->assertSame(0, Payment::acrossTenants()->count());
    }

    public function test_platform_roles_and_non_platform_users(): void
    {
        $invoice = app(SubscriptionService::class)->renew($this->tenant, $this->owner);
        $notice = app(PaymentService::class)->submitNotice($invoice, ['amount' => '1000', 'method' => 'cash', 'reference' => 'N-1'], $this->owner);
        $sub = app(SubscriptionService::class)->current($this->tenant);
        $support = $this->platformOwner([], 'support');
        $admin = $this->platformOwner([], 'administrator');

        // Restaurant owners are not platform users.
        $this->actingAs($this->owner)->get('/platform/subscriptions')->assertForbidden();
        $this->actingAs($this->owner)->get('/platform/plans')->assertForbidden();

        // Support: read-only.
        $this->actingAs($support)->get('/platform/plans')->assertOk();
        $this->actingAs($support)->get('/platform/subscriptions')->assertOk();
        $this->actingAs($support)->get("/platform/invoices/{$invoice->public_id}")->assertOk()->assertDontSee('Record a payment');
        $this->actingAs($support)->post("/platform/payments/{$notice->public_id}/confirm")->assertForbidden();
        $this->actingAs($support)->post("/platform/subscriptions/{$sub->public_id}/extend", ['days' => 30])->assertForbidden();
        $this->actingAs($support)->post("/platform/invoices/{$invoice->public_id}/payments", [
            'amount' => '1', 'method' => 'cash', 'reference' => 'S-1', 'idempotency_key' => (string) Str::ulid(),
        ])->assertForbidden();
        $this->actingAs($support)->get('/platform/plans/create')->assertForbidden();

        // Administrator: billing yes, plan editing no.
        $this->actingAs($admin)->get('/platform/plans/create')->assertForbidden();
        $this->actingAs($admin)->post("/platform/payments/{$notice->public_id}/confirm")->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $notice->refresh()->status->value);
        $this->actingAs($admin)->put('/platform/settings/billing', ['payment_instructions' => 'x'])->assertForbidden();
    }

    public function test_plan_builder_creates_and_edits_plans_for_the_platform_owner_only(): void
    {
        $owner = $this->platformOwner();
        $admin = $this->platformOwner([], 'administrator');
        $business = SubscriptionPlan::query()->where('code', 'business')->firstOrFail();

        // Read-only for administrators: save is refused.
        Livewire::actingAs($admin)->test(SubscriptionPlanBuilder::class, ['plan' => $business])
            ->set('name', 'Hacked')->call('save')->assertForbidden();
        $this->assertSame('Business', $business->refresh()->name);

        // Owner edits price and a limit; the warning names the subscribers.
        Livewire::actingAs($owner)->test(SubscriptionPlanBuilder::class, ['plan' => $business])
            ->assertSee('apply immediately to the 1 restaurant')
            ->set('monthlyPrice', '55000')
            ->set('limits.branches__limit', '4')
            ->set('limits.menu_items__limit', '')
            ->call('save')->assertHasNoErrors()->assertRedirect();
        $business->refresh()->load('prices');
        $this->assertSame('55000.00', (string) $business->priceFor()->price);
        $this->assertSame(4, $business->featureMap()['branches.limit']['limit']);
        $this->assertNull($business->featureMap()['menu_items.limit']['limit']);
        $this->assertSame('50000.00', (string) app(SubscriptionService::class)->current($this->tenant)->price, 'price edits apply to future invoices only');
        $this->assertDatabaseHas('activity_logs', ['action' => 'plan.updated', 'actor_id' => $owner->id]);

        // Create a new plan; codes are validated and unique.
        Livewire::actingAs($owner)->test(SubscriptionPlanBuilder::class)
            ->set('code', 'Bad Code')->set('name', 'X')->set('monthlyPrice', '1')->call('save')->assertHasErrors(['code', 'name']);
        Livewire::actingAs($owner)->test(SubscriptionPlanBuilder::class)
            ->set('code', 'business')->set('name', 'Dup')->set('monthlyPrice', '1')->call('save')->assertHasErrors('code');
        Livewire::actingAs($owner)->test(SubscriptionPlanBuilder::class)
            ->set('code', 'enterprise')->set('name', 'Enterprise')->set('monthlyPrice', '250000')->set('isPublic', false)
            ->set('toggles.custom_domain__enabled', true)->call('save')->assertHasNoErrors();
        $enterprise = SubscriptionPlan::query()->where('code', 'enterprise')->firstOrFail();
        $this->assertFalse($enterprise->is_public);
        $this->assertTrue($enterprise->featureMap()['custom_domain.enabled']['enabled']);

        // Hidden plans are not offered to restaurants.
        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, 'subscription/plan'), ['plan' => 'enterprise'])->assertSessionHasErrors('plan');
        $this->get('/pricing')->assertDontSee('Enterprise')->assertSee('TZS 55,000');

        $this->actingAs($owner)->get('/platform/plans')->assertOk()->assertSee('Enterprise');
        $this->actingAs($owner)->get("/platform/plans/{$enterprise->public_id}")->assertOk();
    }

    public function test_platform_owner_sets_payment_instructions_shown_to_restaurants(): void
    {
        $owner = $this->platformOwner();
        $this->actingAs($owner)->put('/platform/settings/billing', ['payment_instructions' => "Pay to NMB 123\n<script>x</script>"])->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, 'subscription'))
            ->assertSee('Pay to NMB 123')->assertDontSee('<script>x</script>', false);
    }

    public function test_platform_subscription_actions(): void
    {
        $owner = $this->platformOwner();
        $sub = app(SubscriptionService::class)->current($this->tenant);
        $end = $sub->ends_at->copy();

        $this->actingAs($owner)->get("/platform/subscriptions/{$sub->public_id}")->assertOk()->assertSee($this->tenant->name);
        $this->actingAs($owner)->post("/platform/subscriptions/{$sub->public_id}/extend", ['days' => 10])->assertSessionHasNoErrors();
        $this->assertTrue($sub->refresh()->ends_at->equalTo($end->addDays(10)));
        $this->actingAs($owner)->post("/platform/subscriptions/{$sub->public_id}/extend", ['days' => 0])->assertSessionHasErrors('days');
        $this->actingAs($owner)->post("/platform/subscriptions/{$sub->public_id}/plan", ['plan' => 'starter'])->assertSessionHasNoErrors();
        $this->assertSame('starter', app(SubscriptionService::class)->current($this->tenant)->plan->code);
        $this->actingAs($owner)->post("/platform/subscriptions/{$sub->public_id}/renewal")->assertRedirect();
        $this->assertDatabaseHas('activity_logs', ['action' => 'subscription.extended', 'tenant_id' => $this->tenant->id, 'actor_id' => $owner->id]);
    }
}
