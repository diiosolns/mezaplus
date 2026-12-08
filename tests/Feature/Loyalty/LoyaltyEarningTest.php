<?php

namespace Tests\Feature\Loyalty;

use App\Enums\Loyalty\TransactionType;
use App\Exceptions\Customer\CustomerRejected;
use App\Models\Loyalty\LoyaltyPointLot;
use App\Models\Loyalty\LoyaltyTransaction;
use App\Services\Customer\CustomerService;
use App\Services\Customer\CustomerVisitService;
use App\Services\Loyalty\LoyaltyProgramService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Phase 10 earning (ADR-0020 §3–9): points, stamps, bonuses, duplicates and reversal. */
class LoyaltyEarningTest extends TestCase
{
    use BuildsLoyalty, RefreshDatabase;

    public function test_points_are_floor_of_amount_paid_over_spend_unit_times_rate(): void
    {
        ['r' => $r] = $this->loyaltyRestaurant('earn-points');
        $customer = $this->verifiedCustomer($r, 'p@example.com');

        // SRS example: 1 point per TZS 100; four visits of TZS 25,000 earn 1,000 points.
        foreach (range(1, 4) as $i) {
            $this->earn($r, $customer, '25000');
        }
        $this->assertSame(1000, $this->balance($r, $customer));

        // Rounding is always down to whole spend units; 99.99 earns nothing.
        $this->earn($r, $customer, '199.99');
        $this->assertSame(1001, $this->balance($r, $customer));
        $this->earn($r, $customer, '99.99');
        $this->assertSame(1001, $this->balance($r, $customer));

        $account = $this->account($r, $customer);
        $this->assertMatchesRegularExpression('/^\d{8}$/', $account->membership_number);
        $this->assertSame(5, LoyaltyTransaction::acrossTenants()->where('account_id', $account->id)->where('transaction_type', 'earn')->count());
        $this->assertSame([], $this->reconcile($r, $customer));
        // Every earning has its own lot.
        $this->assertSame(1001, (int) LoyaltyPointLot::acrossTenants()->where('account_id', $account->id)->sum('remaining_points'));
    }

    public function test_rate_minimum_spend_and_welcome_bonus(): void
    {
        ['r' => $r] = $this->loyaltyRestaurant('earn-rules', ['earning_rate' => '3', 'spend_unit' => '1000', 'min_spend' => '5000', 'welcome_bonus' => '50']);
        $customer = $this->verifiedCustomer($r, 'rules@example.com');

        // Below the minimum: the visit is recorded but nothing is earned and the customer has not joined.
        $this->earn($r, $customer, '4999.99');
        $this->assertNull($this->account($r, $customer));

        // 12,500 → floor(12.5) × 3 = 36, plus the welcome bonus once.
        $visit = $this->earn($r, $customer, '12500');
        $this->assertSame(86, $this->balance($r, $customer));
        $this->assertSame(2, LoyaltyTransaction::acrossTenants()->where('source_id', $visit->id)->count());
        $this->earn($r, $customer, '5000');
        $this->assertSame(101, $this->balance($r, $customer));
        $this->assertSame(1, LoyaltyTransaction::acrossTenants()->where('transaction_type', 'bonus')->count());
    }

    public function test_stamps_earn_per_visit_at_most_once_per_branch_per_day(): void
    {
        ['r' => $r] = $this->loyaltyRestaurant('earn-stamps', ['program_type' => 'visits', 'earning_rate' => '1', 'spend_unit' => '']);
        $second = $this->addBranch($r->tenant, 'Second Branch');
        $customer = $this->verifiedCustomer($r, 's@example.com');

        $this->earn($r, $customer, '1500');
        $this->earn($r, $customer, '80000');
        $this->assertSame(1, $this->account($r, $customer)->stamps_balance);
        $this->assertSame(0, $this->account($r, $customer)->points_balance);

        // The second branch is not in the programme: no stamp.
        $this->earn($r, $customer, '1500', $second);
        $this->assertSame(1, $this->account($r, $customer)->stamps_balance);

        $this->travel(1)->days();
        $this->earn($r, $customer, '1500');
        $this->assertSame(2, $this->account($r, $customer)->stamps_balance);
    }

    public function test_birthday_bonus_once_a_year_in_the_window(): void
    {
        $this->travelTo(now()->setDate(2027, 5, 7)->setTime(10, 0));
        ['r' => $r] = $this->loyaltyRestaurant('earn-bday', ['birthday_bonus' => '200']);
        $birthday = function (string $email, int $month, int $day, int $savedDaysAgo) use ($r) {
            $customer = $this->verifiedCustomer($r, $email);
            $this->inTenant($r->tenant, fn () => app(CustomerService::class)->updateProfile($customer->fresh(), ['name' => 'B', 'birth_month' => (string) $month, 'birth_day' => (string) $day]));
            DB::table('customers')->where('id', $customer->id)->update(['birthday_set_at' => now()->subDays($savedDaysAgo)]);
            app()->forgetScopedInstances();

            return $customer;
        };

        // In the window (May 10 ± 7 days), birthday saved 40 days ago: bonus once this year.
        $inWindow = $birthday('b@example.com', 5, 10, 40);
        $this->earn($r, $inWindow, '1000');
        $this->assertSame(210, $this->balance($r, $inWindow));
        $this->earn($r, $inWindow, '1000');
        $this->assertSame(220, $this->balance($r, $inWindow));
        $this->assertSame(2027, $this->account($r, $inWindow)->birthday_bonus_year);

        // Outside the window, or a birthday saved only recently: no bonus.
        $outside = $birthday('o@example.com', 8, 1, 40);
        $this->earn($r, $outside, '1000');
        $this->assertSame(10, $this->balance($r, $outside));
        $recent = $birthday('n@example.com', 5, 8, 3);
        $this->earn($r, $recent, '1000');
        $this->assertSame(10, $this->balance($r, $recent));
    }

    public function test_duplicate_receipts_and_retries_never_earn_twice(): void
    {
        ['r' => $r] = $this->loyaltyRestaurant('earn-dup');
        $customer = $this->verifiedCustomer($r, 'dup@example.com');
        $key = (string) Str::uuid();
        $record = fn (string $k, string $receipt) => $this->inTenant($r->tenant, fn () => app(CustomerVisitService::class)->record($customer->fresh(), $r->branch,
            ['receipt' => $receipt, 'amount' => '10000', 'idempotency_key' => $k], $r->owner));

        $record($key, 'R-1');
        $this->assertTrue($record($key, 'R-1')->replayed);
        try {
            $record((string) Str::uuid(), 'r 1');
            $this->fail('duplicate receipt accepted');
        } catch (CustomerRejected $e) {
            $this->assertSame('duplicate_receipt', $e->reason);
        }
        $this->assertSame(100, $this->balance($r, $customer));

        // The ledger refuses a second earning for one visit even when the code is bypassed.
        $tx = LoyaltyTransaction::acrossTenants()->sole();
        $this->expectException(QueryException::class);
        DB::table('loyalty_transactions')->insert(['tenant_id' => $tx->tenant_id, 'account_id' => $tx->account_id, 'public_id' => (string) Str::ulid(),
            'transaction_type' => 'earn', 'unit_type' => 'points', 'amount' => 100, 'balance_after' => 200, 'source_type' => 'customer_visit',
            'source_id' => $tx->source_id, 'idempotency_key' => $tx->idempotency_key, 'occurred_at' => now(), 'created_at' => now()]);
    }

    public function test_paused_archived_restricted_and_blocked_never_earn(): void
    {
        ['r' => $r, 'program' => $program] = $this->loyaltyRestaurant('earn-paused');
        $customer = $this->verifiedCustomer($r, 'pause@example.com');
        $this->earn($r, $customer, '1000');

        $this->inTenant($r->tenant, fn () => app(LoyaltyProgramService::class)->pause($program, $r->owner));
        app()->forgetScopedInstances();
        $this->earn($r, $customer, '1000');
        $this->assertSame(10, $this->balance($r, $customer));

        $this->inTenant($r->tenant, fn () => app(LoyaltyProgramService::class)->resume($program->fresh(), $r->owner));
        app()->forgetScopedInstances();
        $this->setFeature($r, 'loyalty.points.enabled', false);
        $this->earn($r, $customer, '1000');
        $this->assertSame(10, $this->balance($r, $customer));
        $this->setFeature($r, 'loyalty.points.enabled', true);

        $this->inTenant($r->tenant, fn () => app(LoyaltyProgramService::class)->archive($program->fresh(), $r->owner));
        app()->forgetScopedInstances();
        $this->earn($r, $customer, '1000');
        $this->assertSame(10, $this->balance($r, $customer));
        $this->assertSame(1, DB::table('activity_logs')->where('action', 'loyalty.program_archived')->count());
    }

    public function test_visit_reversal_takes_back_earning_and_bonus_but_never_goes_negative(): void
    {
        ['r' => $r, 'program' => $program] = $this->loyaltyRestaurant('earn-reverse', ['welcome_bonus' => '100']);
        $customer = $this->verifiedCustomer($r, 'rev@example.com');
        $first = $this->earn($r, $customer, '10000');
        $this->assertSame(200, $this->balance($r, $customer));

        $this->inTenant($r->tenant, fn () => app(CustomerVisitService::class)->reverse($first, 'Wrong customer selected', $r->owner));
        app()->forgetScopedInstances();
        $this->assertSame(0, $this->balance($r, $customer));
        $this->assertSame(2, LoyaltyTransaction::acrossTenants()->where('transaction_type', TransactionType::Reverse->value)->count());
        $this->assertNull($this->account($r, $customer)->welcome_bonus_at, 'the welcome bonus can be earned again');
        $this->assertSame([], $this->reconcile($r, $customer));

        // Earned and spent: the visit cannot be reversed any more.
        $second = $this->earn($r, $customer, '50000');
        $reward = $this->reward($r, $program, ['required_units' => '550']);
        $this->claimReward($r, $customer, $reward);
        try {
            $this->inTenant($r->tenant, fn () => app(CustomerVisitService::class)->reverse($second, 'Wrong customer selected', $r->owner));
            $this->fail('reversal of spent units accepted');
        } catch (CustomerRejected $e) {
            $this->assertSame('loyalty_spent', $e->reason);
        }
        app()->forgetScopedInstances();
        $this->assertSame(50, $this->balance($r, $customer));
        $this->assertSame('recorded', $second->fresh()->status->value);
        $this->assertSame([], $this->reconcile($r, $customer));
    }
}
