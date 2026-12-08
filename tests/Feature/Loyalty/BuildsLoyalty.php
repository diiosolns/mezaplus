<?php

namespace Tests\Feature\Loyalty;

use App\DTOs\Loyalty\ClaimResult;
use App\DTOs\Tenancy\TenantRegistrationResult;
use App\Exceptions\Loyalty\LoyaltyRejected;
use App\Models\Customer\Customer;
use App\Models\Customer\CustomerVisit;
use App\Models\Loyalty\LoyaltyAccount;
use App\Models\Loyalty\LoyaltyProgram;
use App\Models\Loyalty\LoyaltyReward;
use App\Models\Loyalty\LoyaltyRewardRedemption;
use App\Models\Tenancy\Branch;
use App\Services\Customer\CustomerVisitService;
use App\Services\Loyalty\LoyaltyLedgerService;
use App\Services\Loyalty\LoyaltyProgramService;
use App\Services\Loyalty\LoyaltyRewardService;
use Illuminate\Support\Str;
use Tests\Feature\Customer\BuildsCustomers;

/** Shared set-up for the Phase 10 loyalty tests (ADR-0020). */
trait BuildsLoyalty
{
    use BuildsCustomers;

    /**
     * A live restaurant on a plan with loyalty and an active programme at the primary branch
     * (points: 1 point per TZS 100, no expiry, no bonuses, unless overridden).
     *
     * @return array{r: TenantRegistrationResult, program: LoyaltyProgram}
     */
    protected function loyaltyRestaurant(string $slug, array $program = []): array
    {
        $r = $this->livePortal($slug)['r'];
        $this->setFeature($r, 'loyalty.points.enabled', true);
        $this->setFeature($r, 'loyalty.visits.enabled', true);

        return ['r' => $r, 'program' => $this->activeProgram($r, $program)];
    }

    protected function activeProgram(TenantRegistrationResult $r, array $data = []): LoyaltyProgram
    {
        $program = $this->inTenant($r->tenant, function () use ($r, $data): LoyaltyProgram {
            $service = app(LoyaltyProgramService::class);
            $program = $service->save(null, $data + [
                'name' => 'Mama Rewards',
                'program_type' => 'points',
                'earning_rate' => '1',
                'spend_unit' => '100',
                'branches' => [$r->branch->public_id],
            ], $r->owner);

            return $service->activate($program, $r->owner);
        });
        app()->forgetScopedInstances();

        return $program;
    }

    protected function reward(TenantRegistrationResult $r, LoyaltyProgram $program, array $data = []): LoyaltyReward
    {
        $reward = $this->inTenant($r->tenant, fn () => app(LoyaltyProgramService::class)->saveReward($program, null, $data + [
            'name' => 'TZS 5,000 off',
            'required_units' => '500',
            'reward_type' => 'fixed',
            'reward_value' => '5000',
        ], $r->owner));
        app()->forgetScopedInstances();

        return $reward;
    }

    /** Records a verified visit (which earns); returns the visit. */
    protected function earn(TenantRegistrationResult $r, Customer $customer, string $amount, ?Branch $branch = null, $user = null, ?string $receipt = null): CustomerVisit
    {
        $result = $this->inTenant($r->tenant, fn () => app(CustomerVisitService::class)->record($customer->fresh(), $branch ?? $r->branch, [
            'receipt' => $receipt ?? 'R-'.Str::random(8),
            'amount' => $amount,
            'idempotency_key' => (string) Str::uuid(),
        ], $user ?? $r->owner));
        app()->forgetScopedInstances();

        return $result->visit;
    }

    protected function account(TenantRegistrationResult $r, Customer $customer): ?LoyaltyAccount
    {
        return LoyaltyAccount::acrossTenants()->where('tenant_id', $r->tenant->id)->where('customer_id', $customer->id)->latest('id')->first();
    }

    protected function balance(TenantRegistrationResult $r, Customer $customer): int
    {
        $account = $this->account($r, $customer);

        return $account === null ? 0 : (int) ($account->points_balance + $account->stamps_balance);
    }

    protected function claimReward(TenantRegistrationResult $r, Customer $customer, LoyaltyReward $reward, ?string $key = null): ClaimResult
    {
        $result = $this->inTenant($r->tenant, fn () => app(LoyaltyRewardService::class)->claim($customer->fresh(), $reward, $key ?? (string) Str::uuid()));
        app()->forgetScopedInstances();

        return $result;
    }

    protected function redeemReward(TenantRegistrationResult $r, string $code, array $context = [], $user = null, ?Branch $branch = null): LoyaltyRewardRedemption
    {
        $result = $this->inTenant($r->tenant, fn () => app(LoyaltyRewardService::class)->redeem($code, $branch ?? $r->branch, $context + [
            'receipt' => 'R-'.Str::random(6),
            'idempotency_key' => (string) Str::uuid(),
        ], $user ?? $r->owner));
        app()->forgetScopedInstances();

        return $result;
    }

    /** @return list<string> */
    protected function reconcile(TenantRegistrationResult $r, Customer $customer): array
    {
        $account = $this->account($r, $customer);

        return $this->inTenant($r->tenant, fn () => app(LoyaltyLedgerService::class)->reconcile($account));
    }

    protected function loyaltyRejected(string $reason, \Closure $call): LoyaltyRejected
    {
        try {
            $call();
        } catch (LoyaltyRejected $e) {
            $this->assertSame($reason, $e->reason, $e->getMessage());
            app()->forgetScopedInstances();

            return $e;
        }
        $this->fail('Expected '.$reason);
    }
}
