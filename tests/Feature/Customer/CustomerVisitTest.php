<?php

namespace Tests\Feature\Customer;

use App\Exceptions\Customer\CustomerRejected;
use App\Livewire\Tenant\Customer\VisitRecorder;
use App\Models\Customer\Customer;
use App\Models\Customer\CustomerVisit;
use App\Services\Customer\CustomerService;
use App\Services\Customer\CustomerVisitService;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** Phase 09 staff-verified visits (SRS §07.7 customer_visits, ADR-0019 §11). */
class CustomerVisitTest extends TestCase
{
    use BuildsCustomers, RefreshDatabase;

    private function visit($r, Customer $customer, array $purchase, $user = null, $branch = null)
    {
        return $this->inTenant($r->tenant, fn () => app(CustomerVisitService::class)->record(
            $customer, $branch ?? $r->branch, $purchase + ['idempotency_key' => (string) Str::uuid()], $user ?? $r->owner));
    }

    private function rejectedWith(string $reason, \Closure $call): void
    {
        try {
            $call();
            $this->fail('Expected '.$reason);
        } catch (CustomerRejected $e) {
            $this->assertSame($reason, $e->reason);
        }
    }

    public function test_a_cashier_records_a_visit_with_the_customers_visit_code(): void
    {
        $r = $this->livePortal('visit-code')['r'];
        $customer = $this->verifiedCustomer($r, 'v@example.com');
        $old = $this->inTenant($r->tenant, fn () => app(CustomerService::class)->visitCode($customer));
        $code = $this->inTenant($r->tenant, fn () => app(CustomerService::class)->visitCode($customer->fresh()));
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{6}$/', $code);
        // Showing the code again replaces it; it is only stored hashed.
        $this->assertNull($this->inTenant($r->tenant, fn () => app(CustomerService::class)->findByVisitCode($old)));
        $this->assertStringNotContainsString($code, json_encode(DB::table('customers')->first()));

        $cashier = $this->addMember($r->tenant, 'cashier')->user;
        app(TenantContext::class)->set($r->tenant, $r->tenant->memberships()->where('user_id', $cashier->id)->first());
        Livewire::actingAs($cashier)->test(VisitRecorder::class)
            ->set('lookup', strtolower(substr($code, 0, 3).' '.substr($code, 3)))->call('find')
            ->assertHasNoErrors()->assertSet('customerPublicId', $customer->public_id)
            ->set('receipt', ' r-1001 ')->set('amount', '25,000')->call('record')
            ->assertHasNoErrors()->assertSee('Visit recorded');

        $visit = CustomerVisit::acrossTenants()->sole();
        $this->assertSame(['r-1001', '25000.00', 'staff', 'recorded', $cashier->id, $r->branch->id],
            [$visit->receipt_reference, (string) $visit->purchase_amount, $visit->source->value, $visit->status->value, $visit->verified_by, $visit->branch_id]);
        $this->assertSame(1, DB::table('activity_logs')->where('action', 'customer.visit_recorded')->count());

        // A cashier cannot search by email (no customers.view); an expired code is refused.
        Livewire::actingAs($cashier)->test(VisitRecorder::class)->set('lookup', 'v@example.com')->call('find')->assertHasErrors('lookup');
        $this->travel(11)->minutes();
        Livewire::actingAs($cashier)->test(VisitRecorder::class)->set('lookup', $code)->call('find')->assertHasErrors('lookup');
        // A manager may find the customer by email.
        app(TenantContext::class)->set($r->tenant, $r->membership);
        Livewire::actingAs($r->owner)->test(VisitRecorder::class)->set('lookup', 'V@example.com')->call('find')
            ->assertHasNoErrors()->assertSet('customerPublicId', $customer->public_id);
    }

    public function test_a_receipt_counts_once_per_branch_and_retries_are_idempotent(): void
    {
        $r = $this->livePortal('visit-dup')['r'];
        $customer = $this->verifiedCustomer($r, 'd@example.com');
        $other = $this->verifiedCustomer($r, 'd2@example.com');
        $second = $this->addBranch($r->tenant, 'Second Branch');

        $key = (string) Str::uuid();
        $first = $this->visit($r, $customer, ['receipt' => 'A-1', 'amount' => '10000', 'idempotency_key' => $key]);
        $this->assertFalse($first->replayed);
        $again = $this->visit($r, $customer, ['receipt' => 'a 1', 'amount' => '10000', 'idempotency_key' => $key]);
        $this->assertTrue($again->replayed);
        $this->assertSame($first->visit->id, $again->visit->id);

        // The same receipt, another key or another customer: refused.
        $this->rejectedWith('duplicate_receipt', fn () => $this->visit($r, $customer, ['receipt' => 'A-1', 'amount' => '10000']));
        $this->rejectedWith('duplicate_receipt', fn () => $this->visit($r, $other, ['receipt' => 'a-1', 'amount' => '500']));
        // The same key for another receipt: refused.
        $this->rejectedWith('idempotency', fn () => $this->visit($r, $customer, ['receipt' => 'B-2', 'amount' => '1', 'idempotency_key' => $key]));
        // The same receipt number at another branch is another receipt.
        $this->visit($r, $customer, ['receipt' => 'A-1', 'amount' => '10000'], branch: $second);

        // Validation.
        $this->rejectedWith('amount', fn () => $this->visit($r, $customer, ['receipt' => 'C-1', 'amount' => '0']));
        $this->rejectedWith('amount', fn () => $this->visit($r, $customer, ['receipt' => 'C-1', 'amount' => 'lots']));
        $this->rejectedWith('receipt', fn () => $this->visit($r, $customer, ['receipt' => '', 'amount' => '100']));
        $this->rejectedWith('idempotency', fn () => $this->visit($r, $customer, ['receipt' => 'C-1', 'amount' => '100', 'idempotency_key' => 'short']));
        $this->assertSame(2, CustomerVisit::acrossTenants()->count());

        // The database itself refuses a second recorded visit for the receipt.
        $this->expectException(QueryException::class);
        DB::table('customer_visits')->insert(['tenant_id' => $r->tenant->id, 'public_id' => (string) Str::ulid(), 'customer_id' => $other->id,
            'branch_id' => $r->branch->id, 'receipt_reference' => 'A-1', 'receipt_key' => 'A1', 'purchase_amount' => 1, 'source' => 'staff',
            'idempotency_key' => (string) Str::uuid(), 'status' => 'recorded', 'visited_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_reversal_frees_the_receipt_and_is_limited(): void
    {
        $r = $this->livePortal('visit-reverse')['r'];
        $customer = $this->verifiedCustomer($r, 'rev@example.com');
        $visit = $this->visit($r, $customer, ['receipt' => 'R-9', 'amount' => '9000'])->visit;
        $url = $this->tenantUrl($r->tenant, '/visits/'.$visit->public_id.'/reverse');

        $cashier = $this->addMember($r->tenant, 'cashier')->user;
        $this->actingAs($cashier)->post($url, ['reason' => 'Wrong customer'])->assertForbidden();
        $this->actingAs($r->owner)->post($url, ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->actingAs($r->owner)->post($url, ['reason' => 'Wrong customer'])->assertSessionHasNoErrors();
        $this->assertSame('reversed', $visit->fresh()->status->value);
        $this->assertSame(0, $this->inTenant($r->tenant, fn () => app(CustomerVisitService::class)->countVisits($customer)));
        $this->actingAs($r->owner)->post($url, ['reason' => 'Wrong customer'])->assertSessionHasErrors('reason');

        // The receipt can now be recorded for the right customer.
        $right = $this->verifiedCustomer($r, 'right@example.com');
        $late = $this->visit($r, $right, ['receipt' => 'R-9', 'amount' => '9000'])->visit;
        $this->travel(8)->days();
        $this->rejectedWith('too_late', fn () => $this->inTenant($r->tenant, fn () => app(CustomerVisitService::class)->reverse($late, 'Too late now', $r->owner)));
    }

    public function test_visits_are_limited_to_the_members_branches_and_restaurant(): void
    {
        $r = $this->livePortal('visit-branch')['r'];
        $customer = $this->verifiedCustomer($r, 'b@example.com');
        $second = $this->addBranch($r->tenant, 'Second Branch');
        $cashier = $this->addMember($r->tenant, 'cashier');
        $this->limitToBranches($cashier, [$second]);

        $this->rejectedWith('forbidden', fn () => $this->visit($r, $customer, ['receipt' => 'X-1', 'amount' => '100'], $cashier->user));
        $this->visit($r, $customer, ['receipt' => 'X-1', 'amount' => '100'], $cashier->user, $second);
        $waiter = $this->addMember($r->tenant, 'waiter')->user;
        $this->rejectedWith('forbidden', fn () => $this->visit($r, $customer, ['receipt' => 'X-2', 'amount' => '100'], $waiter));
        $this->actingAs($waiter)->get($this->tenantUrl($r->tenant, '/visits'))->assertForbidden();

        // The cashier's visit list shows only their branch.
        $this->visit($r, $customer, ['receipt' => 'MAIN-7', 'amount' => '100']);
        $this->actingAs($cashier->user)->get($this->tenantUrl($r->tenant, '/visits'))->assertOk()->assertSee('X-1')->assertDontSee('MAIN-7');

        // Another restaurant's customer, branch or visit is out of reach.
        $b = $this->livePortal('visit-branch-b', 'Other')['r'];
        $this->rejectedWith('forbidden', fn () => $this->inTenant($r->tenant, fn () => app(CustomerVisitService::class)->record(
            $customer, $b->branch, ['receipt' => 'Z-1', 'amount' => '1', 'idempotency_key' => (string) Str::uuid()], $r->owner)));
        $visit = CustomerVisit::acrossTenants()->first();
        $this->actingAs($b->owner)->post($this->tenantUrl($b->tenant, '/visits/'.$visit->public_id.'/reverse'), ['reason' => 'Not ours'])->assertNotFound();
        $this->expectException(QueryException::class);
        DB::table('customer_visits')->insert(['tenant_id' => $b->tenant->id, 'public_id' => (string) Str::ulid(), 'customer_id' => $customer->id,
            'branch_id' => $b->branch->id, 'receipt_reference' => 'Q', 'receipt_key' => 'Q', 'purchase_amount' => 1, 'source' => 'staff',
            'idempotency_key' => (string) Str::uuid(), 'status' => 'recorded', 'visited_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_scans_and_portal_views_are_never_visits(): void
    {
        $live = $this->livePortal('visit-scan');
        $this->enableEmail();
        $cookies = $this->signIn('visit-scan', 'scan@example.com');
        $qr = $this->tableCode($live);
        for ($i = 0; $i < 3; $i++) {
            app()->forgetScopedInstances();
            $this->withHeaders($this->phone())->withBrowser($cookies)->get('/q/'.$qr->public_token)->assertRedirect();
            app()->forgetScopedInstances();
            $this->withBrowser($cookies)->get(route('customer.account', ['restaurant' => 'visit-scan']))->assertOk();
        }
        $this->assertSame(0, CustomerVisit::acrossTenants()->count());
        $this->assertGreaterThan(0, DB::table('qr_scan_events')->count());
    }
}
