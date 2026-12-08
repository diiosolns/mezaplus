<?php

namespace Tests\Feature\Loyalty;

use App\Enums\Loyalty\UnitType;
use App\Jobs\Loyalty\ExpireLoyaltyPointsJob;
use App\Models\Loyalty\LoyaltyPointAllocation;
use App\Models\Loyalty\LoyaltyPointLot;
use App\Models\Loyalty\LoyaltyTransaction;
use App\Services\Loyalty\LoyaltyEarningService;
use App\Services\Loyalty\LoyaltyExpiryService;
use App\Services\Loyalty\LoyaltyLedgerService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 10 ledger (ADR-0020 §7–8, §14, §19): immutable signed transactions, lots with
 * earliest-expiry-first allocation, expiry of unused units only (once per lot), audited
 * adjustments that never go below zero, and reconciliation.
 */
class LoyaltyLedgerTest extends TestCase
{
    use BuildsLoyalty, RefreshDatabase;

    private function adjust($r, $customer, string $units, string $reason = 'Goodwill for a late order', ?string $key = null, $user = null)
    {
        $result = $this->inTenant($r->tenant, fn () => app(LoyaltyEarningService::class)->adjust($this->account($r, $customer), $units, $reason, $key ?? (string) Str::uuid(), $user ?? $r->owner));
        app()->forgetScopedInstances();

        return $result;
    }

    public function test_spending_uses_the_earliest_expiring_lot_first_and_records_allocations(): void
    {
        ['r' => $r, 'program' => $program] = $this->loyaltyRestaurant('ledger-fifo', ['expiry_days' => '30']);
        $customer = $this->verifiedCustomer($r, 'fifo@example.com');
        $this->earn($r, $customer, '30000');           // lot A: 300, expires in 30 days
        $this->travel(10)->days();
        $this->earn($r, $customer, '30000');           // lot B: 300, expires in 40 days
        $this->adjust($r, $customer, '100');           // lot C: 100, expires in 40 days

        $reward = $this->reward($r, $program, ['required_units' => '400']);
        $claim = $this->claimReward($r, $customer, $reward)->claim;

        $lots = LoyaltyPointLot::acrossTenants()->orderBy('id')->pluck('remaining_points')->all();
        $this->assertSame([0, 200, 100], $lots, 'lot A first, then B (older than C on the same day)');
        $this->assertSame([-300, -100], LoyaltyPointAllocation::acrossTenants()->where('transaction_id', $claim->claim_transaction_id)->orderBy('id')->pluck('points')->all());
        $this->assertSame(300, $this->balance($r, $customer));
        $this->assertSame([], $this->reconcile($r, $customer));
    }

    public function test_expiry_removes_only_unused_units_and_runs_once_per_lot(): void
    {
        ['r' => $r, 'program' => $program] = $this->loyaltyRestaurant('ledger-expiry', ['expiry_days' => '30']);
        $customer = $this->verifiedCustomer($r, 'exp@example.com');
        $this->earn($r, $customer, '50000');           // 500, expires in 30 days
        $reward = $this->reward($r, $program, ['required_units' => '200']);
        $this->claimReward($r, $customer, $reward);    // 300 left in the lot
        $this->travel(5)->days();
        $this->earn($r, $customer, '10000');           // 100, expires in 35 days

        $this->travel(26)->days();
        (new ExpireLoyaltyPointsJob)->handle(app(LoyaltyExpiryService::class));
        (new ExpireLoyaltyPointsJob)->handle(app(LoyaltyExpiryService::class));
        app()->forgetScopedInstances();

        $this->assertSame(100, $this->balance($r, $customer));
        $expire = LoyaltyTransaction::acrossTenants()->where('transaction_type', 'expire')->sole();
        $this->assertSame(-300, $expire->amount, 'only the unused 300 expire; the 200 spent stay spent');
        $first = LoyaltyPointLot::acrossTenants()->orderBy('id')->first();
        $this->assertSame([0, true], [$first->remaining_points, $first->expired_at !== null]);
        $this->assertSame([], $this->reconcile($r, $customer));

        // The database refuses a second expiry of the same lot.
        $this->expectException(QueryException::class);
        DB::table('loyalty_transactions')->insert(['tenant_id' => $expire->tenant_id, 'account_id' => $expire->account_id, 'public_id' => (string) Str::ulid(),
            'transaction_type' => 'expire', 'unit_type' => 'points', 'amount' => -1, 'balance_after' => 99, 'source_type' => 'point_lot',
            'source_id' => $first->id, 'idempotency_key' => $expire->idempotency_key, 'occurred_at' => now(), 'created_at' => now()]);
    }

    public function test_due_lots_expire_before_a_spend_so_expired_units_cannot_be_used(): void
    {
        ['r' => $r, 'program' => $program] = $this->loyaltyRestaurant('ledger-due', ['expiry_days' => '10']);
        $customer = $this->verifiedCustomer($r, 'due@example.com');
        $this->earn($r, $customer, '50000');
        $reward = $this->reward($r, $program, ['required_units' => '100']);
        $this->travel(11)->days();

        // The job has not run yet: due units are not available, and the claim is refused (its own
        // expiry rolls back with it); the hourly job then records the expiry.
        $available = fn () => $this->inTenant($r->tenant, fn () => app(LoyaltyLedgerService::class)->available($this->account($r, $customer), UnitType::Points));
        $this->assertSame(0, $available());
        $this->loyaltyRejected('insufficient', fn () => $this->claimReward($r, $customer, $reward));
        (new ExpireLoyaltyPointsJob)->handle(app(LoyaltyExpiryService::class));
        $this->assertSame(0, $this->balance($r, $customer));
        $this->assertSame(1, LoyaltyTransaction::acrossTenants()->where('transaction_type', 'expire')->count());
    }

    public function test_adjustments_are_audited_bounded_idempotent_and_never_negative(): void
    {
        ['r' => $r] = $this->loyaltyRestaurant('ledger-adjust');
        $customer = $this->verifiedCustomer($r, 'adj@example.com');
        $this->earn($r, $customer, '10000');
        $key = (string) Str::uuid();

        $tx = $this->adjust($r, $customer, '+250', key: $key);
        $this->assertSame($tx->id, $this->adjust($r, $customer, '250', key: $key)->id, 'a retry does not credit twice');
        $this->assertSame(350, $this->balance($r, $customer));
        $this->assertSame('Goodwill for a late order', $tx->reason);
        $this->assertSame(1, DB::table('activity_logs')->where('action', 'loyalty.adjusted')->count());

        $this->loyaltyRejected('insufficient', fn () => $this->adjust($r, $customer, '-351'));
        $this->loyaltyRejected('invalid', fn () => $this->adjust($r, $customer, '100001'));
        $this->loyaltyRejected('invalid', fn () => $this->adjust($r, $customer, '0'));
        $this->loyaltyRejected('invalid', fn () => $this->adjust($r, $customer, '1.5'));
        $this->loyaltyRejected('reason', fn () => $this->adjust($r, $customer, '10', 'oops'));
        $this->loyaltyRejected('idempotency', fn () => $this->adjust($r, $customer, '-10', key: $key));

        $this->adjust($r, $customer, '-350');
        $this->assertSame(0, $this->balance($r, $customer));

        // Cashiers award but cannot adjust; the balance column itself can never go negative.
        $cashier = $this->addMember($r->tenant, 'cashier')->user;
        $this->loyaltyRejected('forbidden', fn () => $this->adjust($r, $customer, '10', user: $cashier));
        $this->expectException(QueryException::class);
        DB::table('loyalty_accounts')->where('id', $this->account($r, $customer)->id)->update(['points_balance' => -1]);
    }

    public function test_transactions_are_immutable(): void
    {
        ['r' => $r] = $this->loyaltyRestaurant('ledger-immutable');
        $customer = $this->verifiedCustomer($r, 'imm@example.com');
        $this->earn($r, $customer, '10000');
        $tx = LoyaltyTransaction::acrossTenants()->sole();

        $this->expectException(\LogicException::class);
        $tx->forceFill(['amount' => 1000])->save();
    }

    public function test_reconciliation_reports_a_tampered_balance_and_never_repairs_it(): void
    {
        ['r' => $r] = $this->loyaltyRestaurant('ledger-reconcile');
        $customer = $this->verifiedCustomer($r, 'rec@example.com');
        $this->earn($r, $customer, '10000');

        $this->artisan('loyalty:reconcile')->assertExitCode(0);

        DB::table('loyalty_accounts')->where('id', $this->account($r, $customer)->id)->update(['points_balance' => 5000]);
        $this->assertNotSame([], $this->reconcile($r, $customer));
        $this->artisan('loyalty:reconcile')->assertExitCode(1);
        $this->assertSame(5000, $this->account($r, $customer)->points_balance, 'report only, no auto-repair');
        $this->assertGreaterThanOrEqual(1, DB::table('activity_logs')->where('action', 'loyalty.reconcile_mismatch')->count());

        // The ledger and lots still agree: the sum of signed transactions is the true balance.
        $this->assertSame(100, (int) LoyaltyTransaction::acrossTenants()->sum('amount'));
        $this->assertSame(100, $this->inTenant($r->tenant, fn () => app(LoyaltyLedgerService::class)->available($this->account($r, $customer), UnitType::Points)));
    }
}
