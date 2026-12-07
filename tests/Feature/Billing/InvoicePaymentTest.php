<?php

namespace Tests\Feature\Billing;

use App\Enums\Billing\InvoiceStatus;
use App\Enums\Billing\InvoiceType;
use App\Exceptions\Billing\BillingRuleViolation;
use App\Exceptions\Billing\DuplicatePaymentReference;
use App\Exceptions\Billing\InvoiceNotPayable;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Billing\SubscriptionPlan;
use App\Models\Billing\SubscriptionPlanPrice;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PaymentService;
use App\Services\Billing\SubscriptionService;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Invoice totals/snapshots/numbering and manual payments: duplicates, idempotency, partials. */
class InvoicePaymentTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private User $platform;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $r = $this->registerTenant(['slug' => 'pay-test']);
        $this->tenant = $r->tenant;
        $this->owner = $r->owner;
        $this->platform = $this->platformOwner();
    }

    private function invoice(): Invoice
    {
        return app(SubscriptionService::class)->renew($this->tenant, $this->owner);
    }

    private function payments(): PaymentService
    {
        return app(PaymentService::class);
    }

    public function test_invoice_totals_tax_and_numbering(): void
    {
        $this->travelTo(now()->setDate(2027, 3, 1));
        config(['billing.tax_rate' => '18']);

        $invoice = $this->invoice();
        $this->assertSame('50000.00', (string) $invoice->subtotal);
        $this->assertSame('18.00', (string) $invoice->tax_rate);
        $this->assertSame('9000.00', (string) $invoice->tax);
        $this->assertSame('59000.00', (string) $invoice->total);
        $this->assertSame('TZS', $invoice->currency);
        $this->assertSame('business', $invoice->plan_code);
        $this->assertSame('Business', $invoice->plan_name);
        $this->assertMatchesRegularExpression('/^MP-2027-\d{6}$/', $invoice->invoice_number);

        // Numbers increase across restaurants from one sequence.
        $other = $this->registerTenant(['slug' => 'pay-other']);
        $second = app(SubscriptionService::class)->renew($other->tenant, $other->owner);
        $this->assertSame((int) substr($invoice->invoice_number, -6) + 1, (int) substr($second->invoice_number, -6));
    }

    public function test_invoice_is_a_snapshot_that_plan_edits_never_change(): void
    {
        $invoice = $this->invoice();
        $plan = SubscriptionPlan::query()->where('code', 'business')->firstOrFail();
        SubscriptionPlanPrice::query()->where('plan_id', $plan->id)->update(['price' => '75000.00']);
        $plan->forceFill(['name' => 'Business Plus'])->save();

        $invoice->refresh();
        $this->assertSame('50000.00', (string) $invoice->total);
        $this->assertSame('Business', $invoice->plan_name);
        $this->assertSame('50000.00', (string) app(SubscriptionService::class)->current($this->tenant)->price, 'running subscription keeps its price');
    }

    public function test_only_one_open_invoice_per_subscription(): void
    {
        $first = $this->invoice();
        $this->assertSame($first->id, $this->invoice()->id, 'renew returns the open invoice');

        $sub = app(SubscriptionService::class)->current($this->tenant);
        $this->expectException(BillingRuleViolation::class);
        app(InvoiceService::class)->issue($sub, InvoiceType::Renewal, $sub->plan, '1.00', now(), now()->addMonth());
    }

    public function test_database_allows_one_open_invoice_and_rejects_cross_tenant_links(): void
    {
        $open = $this->invoice();
        $row = collect(DB::table('invoices')->where('id', $open->id)->first())
            ->except(['id', 'open_subscription_id'])->all();

        try {
            DB::table('invoices')->insert(['public_id' => (string) Str::ulid(), 'invoice_number' => 'MP-TEST-1'] + $row);
            $this->fail('second open invoice accepted');
        } catch (UniqueConstraintViolationException) {
        }

        // A paid copy is fine; an invoice pointing at another restaurant's subscription is not.
        DB::table('invoices')->insert(['public_id' => (string) Str::ulid(), 'invoice_number' => 'MP-TEST-2', 'status' => 'paid'] + $row);
        $other = $this->registerTenant(['slug' => 'fk-other']);
        $this->expectException(QueryException::class);
        DB::table('invoices')->insert(['public_id' => (string) Str::ulid(), 'invoice_number' => 'MP-TEST-3', 'status' => 'paid', 'tenant_id' => $other->tenant->id] + $row);
    }

    public function test_notice_then_confirmation_pays_the_invoice(): void
    {
        $invoice = $this->invoice();
        $payment = $this->payments()->submitNotice($invoice, ['amount' => '50000', 'method' => 'mobile_money', 'reference' => ' ab12  cd '], $this->owner);

        $this->assertSame('pending', $payment->status->value);
        $this->assertSame('AB12 CD', $payment->reference);
        $this->assertSame(InvoiceStatus::Issued, $invoice->refresh()->status, 'a notice never pays an invoice by itself');

        $this->payments()->confirm($payment, $this->platform);
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);
        $this->assertSame('50000.00', (string) $invoice->amount_paid);
        $this->assertDatabaseHas('activity_logs', ['action' => 'payment.confirmed', 'tenant_id' => $this->tenant->id, 'actor_id' => $this->platform->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'invoice.paid', 'tenant_id' => $this->tenant->id]);

        $this->expectException(BillingRuleViolation::class);
        $this->payments()->confirm($payment, $this->platform);
    }

    public function test_partial_payments_and_overpayment(): void
    {
        $invoice = $this->invoice();
        $this->payments()->record($invoice, ['amount' => '20000', 'method' => 'cash', 'reference' => 'C-1'], $this->platform);
        $this->assertSame(InvoiceStatus::Issued, $invoice->refresh()->status);
        $this->assertSame('30000.00', $invoice->balance());

        try {
            $this->payments()->record($invoice, ['amount' => '30000.01', 'method' => 'cash', 'reference' => 'C-2'], $this->platform);
            $this->fail('overpayment accepted');
        } catch (BillingRuleViolation) {
        }

        $this->payments()->record($invoice, ['amount' => '30000', 'method' => 'cash', 'reference' => 'C-2'], $this->platform);
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);

        $this->expectException(InvoiceNotPayable::class);
        $this->payments()->record($invoice, ['amount' => '1', 'method' => 'cash', 'reference' => 'C-3'], $this->platform);
    }

    public function test_duplicate_references_are_refused_per_method_and_reusable_after_rejection(): void
    {
        $invoice = $this->invoice();
        $notice = $this->payments()->submitNotice($invoice, ['amount' => '1000', 'method' => 'mobile_money', 'reference' => 'MPX1'], $this->owner);

        try {
            $this->payments()->submitNotice($invoice, ['amount' => '1000', 'method' => 'mobile_money', 'reference' => 'mpx1'], $this->owner);
            $this->fail('duplicate accepted');
        } catch (DuplicatePaymentReference) {
        }

        // Another restaurant cannot reuse it either (one bank statement line, one payment).
        $other = $this->registerTenant(['slug' => 'pay-other']);
        $otherInvoice = app(SubscriptionService::class)->renew($other->tenant, $other->owner);
        try {
            $this->payments()->submitNotice($otherInvoice, ['amount' => '1000', 'method' => 'mobile_money', 'reference' => 'MPX1'], $other->owner);
            $this->fail('cross-restaurant duplicate accepted');
        } catch (DuplicatePaymentReference) {
        }

        // Same text with a different method is a different reference.
        $this->payments()->submitNotice($invoice, ['amount' => '1000', 'method' => 'bank_transfer', 'reference' => 'MPX1'], $this->owner);

        // A rejected notice frees its reference.
        $this->payments()->reject($notice, 'Not found on statement', $this->platform);
        $this->payments()->submitNotice($invoice, ['amount' => '1000', 'method' => 'mobile_money', 'reference' => 'MPX1'], $this->owner);
        $this->assertSame(3, Payment::acrossTenants()->where('reference', 'MPX1')->count());
    }

    public function test_idempotency_key_makes_a_double_submit_harmless(): void
    {
        $invoice = $this->invoice();
        $key = (string) Str::ulid();
        $url = $this->tenantUrl($this->tenant, "subscription/invoices/{$invoice->public_id}/payments");
        $input = ['amount' => '50000', 'method' => 'bank_transfer', 'reference' => 'BANK-77', 'idempotency_key' => $key];

        $this->actingAs($this->owner)->post($url, $input)->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post($url, $input)->assertSessionHasNoErrors();
        $this->assertSame(1, Payment::acrossTenants()->count());

        // Same key from the platform, for the same invoice, is also the same payment.
        $first = Payment::acrossTenants()->sole();
        $this->assertSame($first->id, $this->payments()->record($invoice, ['amount' => '50000', 'method' => 'bank_transfer', 'reference' => 'OTHER'], $this->platform, $key)->id);
    }

    public function test_platform_records_payment_over_http_and_access_is_restored(): void
    {
        $this->travelTo(app(SubscriptionService::class)->current($this->tenant)->ends_at->copy()->addDays(30));
        $this->app->forgetScopedInstances();
        $invoice = $this->invoice();

        $this->actingAs($this->platform)->post("/platform/invoices/{$invoice->public_id}/payments", [
            'amount' => '50000', 'method' => 'bank_transfer', 'reference' => 'NMB-001', 'idempotency_key' => (string) Str::ulid(),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->app->forgetScopedInstances();
        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, 'roles'))->assertOk();

        $this->actingAs($this->platform)->post("/platform/invoices/{$invoice->public_id}/payments", [
            'amount' => '1', 'method' => 'bank_transfer', 'reference' => 'NMB-001', 'idempotency_key' => (string) Str::ulid(),
        ])->assertSessionHasErrors();
    }

    public function test_voiding_rejects_pending_notices_and_only_unpaid_invoices_can_be_voided(): void
    {
        $invoice = $this->invoice();
        $notice = $this->payments()->submitNotice($invoice, ['amount' => '1000', 'method' => 'cash', 'reference' => 'V-1'], $this->owner);

        $this->actingAs($this->platform)->post("/platform/invoices/{$invoice->public_id}/void", ['reason' => 'Issued in error'])->assertSessionHasNoErrors();
        $this->assertSame(InvoiceStatus::Void, $invoice->refresh()->status);
        $this->assertSame('rejected', $notice->refresh()->status->value);

        $paid = $this->invoice();
        $this->payments()->record($paid, ['amount' => '100', 'method' => 'cash', 'reference' => 'V-2'], $this->platform);
        $this->actingAs($this->platform)->post("/platform/invoices/{$paid->public_id}/void", ['reason' => 'Nope'])->assertSessionHasErrors('billing');
    }

    public function test_invoice_pages_render_for_tenant_and_platform(): void
    {
        $invoice = $this->invoice();

        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, "subscription/invoices/{$invoice->public_id}"))
            ->assertOk()->assertSee($invoice->invoice_number)->assertSee('TZS 50,000')->assertSee('I have paid');
        $this->actingAs($this->platform)->get("/platform/invoices/{$invoice->public_id}")
            ->assertOk()->assertSee($invoice->invoice_number)->assertSee('Record a payment');
        $this->actingAs($this->platform)->get('/platform/invoices?q='.$invoice->invoice_number)->assertOk()->assertSee($invoice->invoice_number);
        $this->actingAs($this->platform)->get('/platform/subscriptions')->assertOk()->assertSee('pay-test');
        $this->actingAs($this->platform)->get('/platform/payments')->assertOk();
    }
}
