<?php

namespace Tests\Feature\Billing;

use App\DTOs\Billing\PlanChangeResult;
use App\Enums\Billing\InvoiceStatus;
use App\Enums\Billing\InvoiceType;
use App\Exceptions\Billing\BillingRuleViolation;
use App\Exceptions\Billing\QuotaExceeded;
use App\Jobs\Billing\ProcessSubscriptionsJob;
use App\Models\Billing\Invoice;
use App\Models\Billing\InvoiceItem;
use App\Models\Billing\SubscriptionPlan;
use App\Models\Billing\TenantSubscription;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Billing\FeatureAccessService;
use App\Services\Billing\PaymentService;
use App\Services\Billing\SubscriptionService;
use App\Services\Tenancy\BranchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** ADR-0014 decisions 7–8: upgrades (invoice + credit, switch when paid), downgrades at period end. */
class PlanChangeTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private User $platform;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(now()->startOfDay()->setTime(10, 0));
        $r = $this->registerTenant(['slug' => 'plan-change']);
        $this->tenant = $r->tenant;
        $this->owner = $r->owner;
        $this->platform = $this->platformOwner();
    }

    private function plan(string $code): SubscriptionPlan
    {
        return SubscriptionPlan::query()->where('code', $code)->firstOrFail();
    }

    private function sub(): TenantSubscription
    {
        return app(SubscriptionService::class)->current($this->tenant);
    }

    private function change(string $code): PlanChangeResult
    {
        $this->app->forgetScopedInstances();

        return app(SubscriptionService::class)->changePlan($this->tenant, $this->plan($code), $this->owner);
    }

    private function pay(Invoice $invoice, string $ref): void
    {
        app(PaymentService::class)->record($invoice->refresh(), ['amount' => $invoice->balance(), 'method' => 'bank_transfer', 'reference' => $ref], $this->platform);
    }

    /** Ends the trial with a paid month on Business (period starts at the trial end). */
    private function becomePaid(): Invoice
    {
        $invoice = app(SubscriptionService::class)->renew($this->tenant, $this->owner);
        $this->pay($invoice, 'TRX-FIRST');
        $this->travelTo($this->sub()->ends_at->copy()->subMonthNoOverflow()); // start of the paid month

        return $invoice;
    }

    public function test_during_a_trial_the_plan_switches_immediately_and_keeps_the_trial_dates(): void
    {
        $end = $this->sub()->ends_at->copy();

        $this->assertSame(PlanChangeResult::SWITCHED, $this->change('premium')->outcome);
        $sub = $this->sub();
        $this->assertSame('premium', $sub->plan->code);
        $this->assertSame('100000.00', (string) $sub->price);
        $this->assertTrue($sub->ends_at->equalTo($end));
        $this->assertTrue($sub->is_trial);
        $this->assertSame(0, Invoice::acrossTenants()->count());
    }

    public function test_upgrade_issues_an_invoice_with_a_credit_and_switches_when_paid(): void
    {
        $this->becomePaid();
        $sub = $this->sub();
        $this->travel(10)->days(); // ~1/3 of the paid month used

        $result = $this->change('premium');
        $this->assertSame(PlanChangeResult::INVOICED, $result->outcome);
        $this->assertSame('business', $this->sub()->plan->code, 'not switched until paid');

        $invoice = $result->invoice;
        $items = InvoiceItem::acrossTenants()->where('invoice_id', $invoice->id)->orderBy('id')->get();
        $total = $sub->ends_at->getTimestamp() - $sub->ends_at->copy()->subMonthNoOverflow()->getTimestamp();
        $remaining = $sub->ends_at->getTimestamp() - now()->getTimestamp();
        $expectedCredit = intdiv(50000 * $remaining, $total);
        $this->assertSame(InvoiceType::Upgrade, $invoice->type);
        $this->assertCount(2, $items);
        $this->assertSame('-'.$expectedCredit.'.00', (string) $items[1]->amount);
        $this->assertSame((100000 - $expectedCredit).'.00', (string) $invoice->total);

        $this->pay($invoice, 'TRX-UPGRADE');
        $sub = $this->sub()->refresh();
        $this->assertSame('premium', $sub->plan->code);
        $this->assertSame('100000.00', (string) $sub->price);
        $this->assertTrue($sub->ends_at->equalTo(now()->addMonthNoOverflow()), 'new period starts at payment');
    }

    public function test_downgrade_is_scheduled_for_period_end_and_applied_by_the_job(): void
    {
        $this->becomePaid();
        $end = $this->sub()->ends_at->copy();

        $this->assertSame(PlanChangeResult::SCHEDULED, $this->change('starter')->outcome);
        $sub = $this->sub();
        $this->assertSame('business', $sub->plan->code);
        $this->assertSame('starter', $sub->pendingPlan->code);
        $this->assertTrue($sub->pending_plan_starts_at->equalTo($end));

        // Choosing the current plan again withdraws the downgrade.
        $this->assertSame(PlanChangeResult::UNSCHEDULED, $this->change('business')->outcome);
        $this->assertNull($this->sub()->pending_plan_id);

        $this->change('starter');
        // The renewal invoice is for the new plan at its price.
        $this->travelTo($end->copy()->subDays(7));
        $this->app->forgetScopedInstances();
        ProcessSubscriptionsJob::dispatchSync();
        $renewal = Invoice::acrossTenants()->where('status', 'issued')->sole();
        $this->assertSame('starter', $renewal->plan_code);
        $this->assertSame('20000.00', (string) $renewal->total);

        $this->travelTo($end->copy()->addMinute());
        $this->app->forgetScopedInstances();
        $this->assertSame(3, app(FeatureAccessService::class)->limit($this->tenant, 'employees.limit'), 'starter limits apply from the period end');
        ProcessSubscriptionsJob::dispatchSync();
        $sub = $this->sub()->refresh();
        $this->assertSame('starter', $sub->plan->code);
        $this->assertSame('20000.00', (string) $sub->price);
        $this->assertNull($sub->pending_plan_id);
    }

    public function test_over_limit_after_downgrade_keeps_data_but_blocks_additions(): void
    {
        $this->addBranch($this->tenant, 'Second');
        $this->change('starter'); // trial: immediate
        $this->app->forgetScopedInstances();

        $features = app(FeatureAccessService::class);
        $summary = $features->summary($this->tenant);
        $this->assertSame(['limit' => 1, 'usage' => 2, 'over' => true], $summary['branches.limit']);

        $this->expectException(QuotaExceeded::class);
        $this->inTenant($this->tenant, fn () => app(BranchService::class)->create(['name' => 'Third', 'slug' => 'third'], $this->owner));
    }

    public function test_subscription_page_warns_about_limits_on_smaller_plans(): void
    {
        $this->addBranch($this->tenant, 'Second');

        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, 'subscription'))
            ->assertOk()
            ->assertSee('You are over this plan&#039;s limits for:', false)
            ->assertSee('Choose Premium');
    }

    public function test_upgrade_is_refused_while_an_invoice_is_partly_paid(): void
    {
        $this->becomePaid();
        $renewal = app(SubscriptionService::class)->renew($this->tenant, $this->owner);
        app(PaymentService::class)->record($renewal, ['amount' => '1000', 'method' => 'cash', 'reference' => 'PART-1'], $this->platform);

        $this->expectException(BillingRuleViolation::class);
        $this->change('premium');
    }

    public function test_owner_changes_plan_over_http_and_non_owner_cannot(): void
    {
        $manager = $this->addMember($this->tenant, 'manager');

        $this->actingAs($manager->user)->post($this->tenantUrl($this->tenant, 'subscription/plan'), ['plan' => 'starter'])->assertForbidden();
        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, 'subscription/plan'), ['plan' => 'starter'])->assertSessionHas('status');
        $this->assertSame('starter', $this->sub()->plan->code);

        // Archived or unknown plans are refused.
        $this->plan('premium')->forceFill(['status' => 'archived'])->save();
        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, 'subscription/plan'), ['plan' => 'premium'])->assertSessionHasErrors('plan');
        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, 'subscription/plan'), ['plan' => 'nope'])->assertSessionHasErrors('plan');
        $this->assertDatabaseHas('activity_logs', ['action' => 'subscription.plan_changed', 'tenant_id' => $this->tenant->id]);
    }

    public function test_voided_renewal_is_reissued_after_a_plan_choice(): void
    {
        $this->becomePaid();
        $renewal = app(SubscriptionService::class)->renew($this->tenant, $this->owner);

        $this->change('starter');

        $this->assertSame(InvoiceStatus::Void, $renewal->refresh()->status);
        $this->assertSame('starter', Invoice::acrossTenants()->where('status', 'issued')->sole()->plan_code);
    }
}
