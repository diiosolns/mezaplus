<?php

namespace Tests\Feature\Billing;

use App\Enums\Billing\InvoiceStatus;
use App\Enums\Billing\InvoiceType;
use App\Enums\Billing\SubscriptionStatus;
use App\Events\Billing\SubscriptionExpired;
use App\Jobs\Billing\ProcessSubscriptionsJob;
use App\Jobs\Billing\SendSubscriptionRemindersJob;
use App\Models\Billing\Invoice;
use App\Models\Billing\TenantSubscription;
use App\Models\Tenancy\Tenant;
use App\Models\Tenancy\TenantMembership;
use App\Models\User;
use App\Notifications\Billing\SubscriptionReminderNotification;
use App\Services\Billing\PaymentService;
use App\Services\Billing\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ADR-0014 lifecycle: trial → (renewal invoice) → payment extends without a gap; unpaid
 * → grace (full access, warning) → restricted (redirect to the subscription page, data
 * kept); payment while restricted starts a new period now; cancellation ends without grace.
 */
class SubscriptionLifecycleTest extends TestCase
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
        $r = $this->registerTenant(['slug' => 'life-cycle']);
        $this->tenant = $r->tenant;
        $this->owner = $r->owner;
        $this->platform = $this->platformOwner();
    }

    private function sub(): TenantSubscription
    {
        return app(SubscriptionService::class)->current($this->tenant);
    }

    private function subStatus(): SubscriptionStatus
    {
        return app(SubscriptionService::class)->statusOf($this->tenant);
    }

    private function pay(Invoice $invoice, string $reference): void
    {
        app(PaymentService::class)->record($invoice->refresh(), ['amount' => $invoice->balance(), 'method' => 'bank_transfer', 'reference' => $reference], $this->platform);
    }

    private function runJobs(): void
    {
        $this->app->forgetScopedInstances();
        ProcessSubscriptionsJob::dispatchSync();
    }

    public function test_registration_starts_a_14_day_trial_on_the_default_business_plan(): void
    {
        $sub = $this->sub();

        $this->assertSame('business', $sub->plan->code);
        $this->assertTrue($sub->is_trial);
        $this->assertSame(SubscriptionStatus::Trialing, $this->subStatus());
        $this->assertTrue($sub->ends_at->equalTo(now()->addDays(14)));
        $this->assertTrue($sub->grace_ends_at->equalTo(now()->addDays(21)));
        $this->assertSame('50000.00', (string) $sub->price);
        $this->assertSame('TZS', $sub->currency);
        $this->assertSame(0, Invoice::acrossTenants()->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'subscription.started', 'tenant_id' => $this->tenant->id]);
    }

    public function test_the_chosen_plan_and_paid_start_are_honoured(): void
    {
        $starter = $this->registerTenant(['slug' => 'starter-one', 'plan' => 'starter']);
        $paid = $this->registerTenant(['slug' => 'paid-one', 'plan' => 'premium', 'subscription_start' => 'paid']);

        $this->assertSame('starter', app(SubscriptionService::class)->current($starter->tenant)->plan->code);
        $paidSub = app(SubscriptionService::class)->current($paid->tenant);
        $this->assertFalse($paidSub->is_trial);
        $this->assertSame(SubscriptionStatus::Active, app(SubscriptionService::class)->effectiveStatus($paidSub));
        $invoice = Invoice::acrossTenants()->where('tenant_id', $paid->tenant->id)->sole();
        $this->assertSame(InvoiceType::Initial, $invoice->type);
        $this->assertSame('100000.00', (string) $invoice->total);
    }

    public function test_trial_to_paid_renewal_extends_from_the_old_end_without_a_gap(): void
    {
        $end = $this->sub()->ends_at->copy();

        // 7 days before the end the hourly job issues the renewal invoice (once).
        $this->travelTo($end->copy()->subDays(8));
        $this->runJobs();
        $this->assertSame(0, Invoice::acrossTenants()->count());
        $this->travelTo($end->copy()->subDays(7));
        $this->runJobs();
        $this->runJobs();
        $invoice = Invoice::acrossTenants()->sole();
        $this->assertSame(InvoiceType::Renewal, $invoice->type);
        $this->assertTrue($invoice->period_starts_at->equalTo($end));

        $this->pay($invoice, 'TRX-RENEW-1');

        $sub = $this->sub()->refresh();
        $this->assertFalse($sub->is_trial);
        $this->assertTrue($sub->ends_at->equalTo($end->copy()->addMonthNoOverflow()), 'new period starts at the old end');
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $this->subStatus());
    }

    public function test_unpaid_subscription_moves_through_grace_to_restricted_and_back(): void
    {
        Event::fake([SubscriptionExpired::class]);
        $end = $this->sub()->ends_at->copy();
        $dashboard = $this->tenantUrl($this->tenant, 'roles');

        // Grace: full access with a warning banner.
        $this->travelTo($end->copy()->addDay());
        $this->assertSame(SubscriptionStatus::Grace, $this->subStatus());
        $this->actingAs($this->owner)->get($dashboard)->assertOk()->assertSee('Payment is overdue');

        // Restricted after grace: workspace modules redirect to the subscription page.
        $this->travelTo($end->copy()->addDays(7)->addMinute());
        $this->app->forgetScopedInstances();
        $this->assertSame(SubscriptionStatus::Restricted, $this->subStatus());
        $this->actingAs($this->owner)->get($dashboard)->assertRedirect($this->tenantUrl($this->tenant, 'subscription'));
        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, 'dashboard'))->assertOk()->assertSee('Your subscription has ended');

        // The job persists the transition once and dispatches SubscriptionExpired once.
        $this->runJobs();
        $this->runJobs();
        Event::assertDispatchedTimes(SubscriptionExpired::class, 1);
        $sub = $this->sub()->refresh();
        $this->assertSame(SubscriptionStatus::Restricted, $sub->status);
        $this->assertNotNull($sub->restricted_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'subscription.status_changed', 'tenant_id' => $this->tenant->id]);

        // Payment while restricted starts a new period now and restores access at once.
        $invoice = Invoice::acrossTenants()->where('status', 'issued')->sole();
        $this->pay($invoice, 'TRX-LATE-1');
        $this->app->forgetScopedInstances();
        $sub = $this->sub()->refresh();
        $this->assertTrue($sub->ends_at->equalTo(now()->addMonthNoOverflow()));
        $this->assertNull($sub->restricted_at);
        $this->assertSame(SubscriptionStatus::Active, $this->subStatus());
        $this->actingAs($this->owner)->get($dashboard)->assertOk();
    }

    public function test_recovery_pages_stay_reachable_while_restricted(): void
    {
        $member = $this->addMember($this->tenant, 'waiter');
        $this->travelTo($this->sub()->ends_at->copy()->addDays(30));
        $this->app->forgetScopedInstances();
        $invoice = app(SubscriptionService::class)->renew($this->tenant, $this->owner);
        $this->app->forgetScopedInstances();

        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, 'subscription'))->assertOk()->assertSee(__('Pay invoice :number', ['number' => $invoice->invoice_number]));
        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, "subscription/invoices/{$invoice->public_id}"))->assertOk()->assertSee($invoice->invoice_number);
        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, 'employees'))->assertOk();
        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, 'branches'))->assertOk();
        $this->actingAs($this->owner)->patch($this->tenantUrl($this->tenant, "employees/{$member->public_id}/status"), ['status' => 'inactive'])->assertSessionHas('status');
        $this->assertFalse($member->refresh()->isActive());

        // Reporting a payment works while restricted.
        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, "subscription/invoices/{$invoice->public_id}/payments"), [
            'amount' => $invoice->balance(), 'method' => 'mobile_money', 'reference' => 'mp123abc', 'idempotency_key' => (string) Str::ulid(),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('payments', ['invoice_id' => $invoice->id, 'status' => 'pending', 'reference' => 'MP123ABC']);

        // Everything else is blocked, including additions and Livewire updates; nothing deleted.
        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, 'employees/create'))->assertRedirect($this->tenantUrl($this->tenant, 'subscription'));
        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, 'branches'), ['name' => 'New', 'slug' => 'new'])->assertRedirect($this->tenantUrl($this->tenant, 'subscription'));
        $this->actingAs($this->owner)->patch($this->tenantUrl($this->tenant, "employees/{$member->public_id}/status"), ['status' => 'active'])->assertSessionHasErrors('status');
        $this->assertSame(2, TenantMembership::acrossTenants()->where('tenant_id', $this->tenant->id)->count());

        // Staff without billing access are sent to the dashboard, which explains.
        $manager = $this->addMember($this->tenant, 'manager');
        $this->actingAs($manager->user)->get($this->tenantUrl($this->tenant, 'roles'))->assertRedirect($this->tenantUrl($this->tenant, 'dashboard'));
        $this->actingAs($manager->user)->get($this->tenantUrl($this->tenant, 'dashboard'))->assertOk()->assertSee('Ask the owner to renew it');
    }

    public function test_public_menu_visibility_follows_the_grace_policy(): void
    {
        $service = app(SubscriptionService::class);
        $end = $this->sub()->ends_at->copy();

        $this->assertTrue($service->publicMenuVisible($this->tenant));
        $this->travelTo($end->copy()->addDay());
        $this->assertTrue($service->publicMenuVisible($this->tenant));
        $this->travelTo($end->copy()->addDays(8));
        $this->assertFalse($service->publicMenuVisible($this->tenant));

        config(['billing.restricted.public_menu_during_grace' => false]);
        $this->travelTo($end->copy()->addDay());
        $this->assertFalse($service->publicMenuVisible($this->tenant));
    }

    public function test_grace_days_are_configurable(): void
    {
        config(['billing.grace_days' => 2]);
        $r = $this->registerTenant(['slug' => 'short-grace']);
        $sub = app(SubscriptionService::class)->current($r->tenant);

        $this->travelTo($sub->ends_at->copy()->addDays(2)->addMinute());
        $this->assertSame(SubscriptionStatus::Restricted, app(SubscriptionService::class)->statusOf($r->tenant));
    }

    public function test_cancellation_ends_at_period_end_without_grace_and_can_be_undone(): void
    {
        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, 'subscription/cancel'), ['confirm_slug' => 'wrong'])->assertSessionHasErrors('confirm_slug');
        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, 'subscription/cancel'), ['confirm_slug' => 'life-cycle'])->assertSessionHasNoErrors();
        $this->assertTrue($this->sub()->cancel_at_period_end);

        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, 'subscription/resume'))->assertSessionHasNoErrors();
        $this->assertFalse($this->sub()->cancel_at_period_end);

        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, 'subscription/cancel'), ['confirm_slug' => 'life-cycle']);
        $end = $this->sub()->ends_at->copy();
        $this->travelTo($end->copy()->addMinute());
        $this->assertSame(SubscriptionStatus::Restricted, $this->subStatus(), 'no grace after cancellation');
        $this->assertDatabaseHas('activity_logs', ['action' => 'subscription.cancelled', 'tenant_id' => $this->tenant->id]);
    }

    public function test_reminders_are_sent_once_each_and_restriction_notifies_the_owner(): void
    {
        $end = $this->sub()->ends_at->copy();
        $sent = fn (): int => count(Notification::sent($this->owner, SubscriptionReminderNotification::class));

        $this->travelTo($end->copy()->subDays(6));
        SendSubscriptionRemindersJob::dispatchSync();
        SendSubscriptionRemindersJob::dispatchSync();
        $this->assertSame(1, $sent());

        $this->travelTo($end->copy()->subHours(20));
        SendSubscriptionRemindersJob::dispatchSync();
        $this->assertSame(2, $sent(), 'the 1-day reminder (the 3-day one was skipped as passed)');

        $this->travelTo($end->copy()->addHour());
        SendSubscriptionRemindersJob::dispatchSync();
        SendSubscriptionRemindersJob::dispatchSync();
        $this->assertSame(3, $sent(), 'grace notice once');

        $this->travelTo($end->copy()->addDays(8));
        $this->runJobs(); // dispatches SubscriptionExpired → listener notifies the owner
        Notification::assertSentTo($this->owner, SubscriptionReminderNotification::class, fn ($n) => $n->kind === SubscriptionReminderNotification::RESTRICTED);
        $this->assertSame(4, $sent());
    }

    public function test_backfill_command_gives_existing_restaurants_a_trial(): void
    {
        $legacy = $this->registerTenant(['slug' => 'legacy-place']);
        TenantSubscription::acrossTenants()->where('tenant_id', $legacy->tenant->id)->delete();
        $this->assertSame(SubscriptionStatus::Restricted, app(SubscriptionService::class)->statusOf($legacy->tenant), 'no subscription fails closed');

        $this->artisan('mezaplus:billing:backfill', ['--dry-run' => true])->expectsOutputToContain('legacy-place')->assertSuccessful();
        $this->assertNull(app(SubscriptionService::class)->current($legacy->tenant));

        $this->artisan('mezaplus:billing:backfill')->assertSuccessful();
        $this->artisan('mezaplus:billing:backfill')->expectsOutputToContain('nothing to do')->assertSuccessful();

        $sub = app(SubscriptionService::class)->current($legacy->tenant);
        $this->assertSame('business', $sub->plan->code);
        $this->assertSame(SubscriptionStatus::Trialing, app(SubscriptionService::class)->effectiveStatus($sub));
        $this->assertSame(2, TenantSubscription::acrossTenants()->count());
    }
}
