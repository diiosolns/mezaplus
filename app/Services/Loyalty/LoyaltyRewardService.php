<?php

namespace App\Services\Loyalty;

use App\DTOs\Loyalty\ClaimResult;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Customer\CustomerStatus;
use App\Enums\Loyalty\AccountStatus;
use App\Enums\Loyalty\ClaimStatus;
use App\Enums\Loyalty\ProgramStatus;
use App\Enums\Loyalty\RewardStatus;
use App\Enums\Loyalty\TransactionType;
use App\Events\Loyalty\LoyaltyRewardClaimed;
use App\Events\Loyalty\LoyaltyRewardRedeemed;
use App\Exceptions\Campaign\CampaignRuleViolation;
use App\Exceptions\Loyalty\LoyaltyRejected;
use App\Models\Customer\Customer;
use App\Models\Loyalty\LoyaltyAccount;
use App\Models\Loyalty\LoyaltyProgram;
use App\Models\Loyalty\LoyaltyReward;
use App\Models\Loyalty\LoyaltyRewardClaim;
use App\Models\Loyalty\LoyaltyRewardRedemption;
use App\Models\Loyalty\LoyaltyTransaction;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Services\Audit\AuditService;
use App\Services\Billing\FeatureAccessService;
use App\Services\Billing\SubscriptionService;
use App\Services\Campaign\CampaignInput;
use App\Support\Receipt;
use App\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * SRS §10 LoyaltyRewardService: claim(account, reward); redeem(claim, context) (ADR-0020 §10–13).
 *
 * State machine (ClaimStatus): issued → redeemed | expired | void; redeemed → void (reversal).
 * - claim(): checks the balance and deducts the units at once (claim entry), issues a reward
 *   voucher valid `validity_days`, counts the reward's stock and the member's limit. Locks
 *   customer → reward → account → lots, so two phones of one member cannot overdraw and two
 *   members cannot take the last item of a limited stock.
 * - redeem(): staff at a programme branch, once per claim (unique claim_id, claim row lock),
 *   with the receipt; idempotent. Issued vouchers stay redeemable while the subscription is
 *   restricted (ADR-0014) and after the programme is paused or archived.
 * - void() (loyalty.adjust, reason): an issued voucher is cancelled and the units refunded.
 * - reverseRedemption() (loyalty.adjust, within 7 days, reason): the claim is voided and the
 *   units refunded.
 * - expire(): ExpireRewardClaimsJob; unused vouchers past their expiry are refunded.
 * Refunds go back to the original lots or, for lots that expired meanwhile, into a new lot
 * valid `loyalty.refund_lot_days` (LoyaltyLedgerService::refund). The stock is given back.
 * Closed accounts (erased customers) are voided without refund.
 */
class LoyaltyRewardService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantAccessService $access,
        private readonly AuditService $audit,
        private readonly FeatureAccessService $features,
        private readonly SubscriptionService $subscriptions,
        private readonly LoyaltyLedgerService $ledger,
    ) {}

    /** The live programme when members can claim now (active or paused, on the plan). */
    public function claimingProgram(Tenant $tenant): ?LoyaltyProgram
    {
        $program = LoyaltyProgram::query()->whereIn('status', [ProgramStatus::Active->value, ProgramStatus::Paused->value])->first();

        return $program !== null && $this->features->enabled($tenant, $program->program_type->feature()) ? $program : null;
    }

    /** Whether reward vouchers can be redeemed at all for this restaurant now. */
    public function redeemable(Tenant $tenant): bool
    {
        if ($this->features->enabled($tenant, 'loyalty.points.enabled') || $this->features->enabled($tenant, 'loyalty.visits.enabled')) {
            return true;
        }

        return $this->subscriptions->statusOf($tenant) === SubscriptionStatus::Restricted
            && (bool) config('billing.restricted.redeem_issued_vouchers', true);
    }

    /** @throws LoyaltyRejected */
    public function claim(Customer $customer, LoyaltyReward $reward, mixed $key): ClaimResult
    {
        $tenant = $this->context->tenantOrFail('claim reward');
        $key = (string) $key;
        if (preg_match('/^[A-Za-z0-9\-]{16,64}$/', $key) !== 1) {
            throw new LoyaltyRejected('idempotency', __('This page was open too long or was already used. Please try again.'));
        }
        if (($replay = $this->claimReplay($key, $customer, $reward)) !== null) {
            return $replay;
        }
        $program = $this->claimingProgram($tenant);
        if ($program === null || $reward->program_id !== $program->id) {
            throw new LoyaltyRejected('unavailable', __('This reward is not available at the moment.'));
        }

        try {
            return DB::transaction(function () use ($customer, $reward, $program, $key, $tenant): ClaimResult {
                $lockedCustomer = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
                if ($lockedCustomer->status !== CustomerStatus::Active) {
                    throw new LoyaltyRejected('customer', __('This account cannot be used. Please speak to the restaurant.'));
                }
                $lockedReward = LoyaltyReward::query()->whereKey($reward->id)->lockForUpdate()->firstOrFail();
                $account = LoyaltyAccount::query()->where('customer_id', $customer->id)->where('program_id', $program->id)->lockForUpdate()->first();
                if (($replay = $this->claimReplay($key, $customer, $reward)) !== null) {
                    return $replay;
                }
                if ($lockedReward->status !== RewardStatus::Active) {
                    throw new LoyaltyRejected('unavailable', __('This reward is not available at the moment.'));
                }
                if ($account === null || $account->status !== AccountStatus::Active) {
                    throw new LoyaltyRejected('not_member', __('Join the loyalty programme first.'));
                }
                if ($lockedReward->stock_limit !== null && $lockedReward->claimed_count >= $lockedReward->stock_limit) {
                    throw new LoyaltyRejected('stock', __('This reward has run out.'));
                }
                if ($lockedReward->per_customer_limit !== null && LoyaltyRewardClaim::query()->where('account_id', $account->id)
                    ->where('reward_id', $lockedReward->id)->whereIn('status', [ClaimStatus::Issued->value, ClaimStatus::Redeemed->value])->count() >= $lockedReward->per_customer_limit) {
                    throw new LoyaltyRejected('limit', __('You have already claimed this reward as often as allowed.'));
                }

                $unit = $program->unit();
                try {
                    $tx = $this->ledger->debit($account, TransactionType::Claim, $unit, $lockedReward->required_units, LoyaltyTransaction::SOURCE_CLAIM,
                        null, 'claim:'.$key, null, null, null);
                } catch (LoyaltyRejected) {
                    throw new LoyaltyRejected('insufficient', __('You need :units for this reward; you have :have.', [
                        'units' => $unit->format($lockedReward->required_units), 'have' => $unit->format($this->ledger->available($account, $unit)),
                    ]));
                }

                $code = RewardCode::generate();
                $claim = new LoyaltyRewardClaim;
                $claim->forceFill([
                    'account_id' => $account->id,
                    'reward_id' => $lockedReward->id,
                    'code_hash' => RewardCode::hash($tenant->id, $code),
                    'code_suffix' => substr($code, -4),
                    'code_ciphertext' => encrypt($code),
                    'unit_type' => $unit,
                    'units_spent' => $lockedReward->required_units,
                    'status' => ClaimStatus::Issued,
                    'claim_transaction_id' => $tx->id,
                    'idempotency_key' => $key,
                    'claimed_at' => now(),
                    'expires_at' => now()->addDays($lockedReward->validity_days),
                ])->save();
                $lockedReward->forceFill(['claimed_count' => $lockedReward->claimed_count + 1])->save();
                $lockedCustomer->forceFill(['last_seen_at' => now()])->save();

                $this->audit->record('loyalty.reward_claimed', $claim, [
                    'reward' => $lockedReward->name, 'units' => $lockedReward->required_units, 'suffix' => $claim->code_suffix, 'balance' => $account->balance($unit),
                ], actorType: 'customer', actorId: $customer->id);
                LoyaltyRewardClaimed::dispatch($tenant->id, $account->id, $customer->id, null, $claim->id, $lockedReward->required_units);

                return new ClaimResult($claim, false);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            return $this->claimReplay($key, $customer, $reward)
                ?? throw new LoyaltyRejected('retry', __('Something went wrong. Please try again.'));
        }
    }

    /** A usable or used reward voucher by its code, for staff (no state change). */
    public function find(string $input): ?LoyaltyRewardClaim
    {
        $tenant = $this->context->tenantOrFail('find reward voucher');
        $code = RewardCode::normalize($input);

        return $code === null ? null : LoyaltyRewardClaim::query()->where('code_hash', RewardCode::hash($tenant->id, $code))
            ->with(['reward.item', 'account.customer', 'redemption'])->first();
    }

    /**
     * Staff redeem a reward voucher once (SRS POST /loyalty/redeem).
     *
     * @param  array{receipt?: mixed, amount?: mixed, idempotency_key?: mixed}  $context
     *
     * @throws LoyaltyRejected
     */
    public function redeem(string $code, Branch $branch, array $context, User $actor): LoyaltyRewardRedemption
    {
        $tenant = $this->context->tenantOrFail('redeem reward');
        if ($branch->tenant_id !== $tenant->id || ! $this->access->can($actor, 'loyalty.redeem', $tenant, $branch)) {
            throw new LoyaltyRejected('forbidden', __('You are not allowed to redeem rewards at this branch.'), 'branch');
        }
        if (! $this->redeemable($tenant)) {
            throw new LoyaltyRejected('plan', __('Your plan does not include loyalty.'));
        }
        $key = (string) ($context['idempotency_key'] ?? '');
        if (preg_match('/^[A-Za-z0-9\-]{16,64}$/', $key) !== 1) {
            throw new LoyaltyRejected('idempotency', __('The request is missing its identifier. Reload the page and try again.'));
        }
        [$receipt, $receiptKey] = Receipt::normalise($context['receipt'] ?? null)
            ?? throw new LoyaltyRejected('receipt', __('Enter the receipt number (letters, digits, spaces and - / # . only).'), 'receipt');
        try {
            $amount = CampaignInput::amount($context['amount'] ?? null, 'amount', false);
        } catch (CampaignRuleViolation) {
            throw new LoyaltyRejected('amount', __('Enter the purchase amount such as 15000 or 4500.50.'), 'amount');
        }
        if ($amount !== null && (float) $amount <= 0) {
            throw new LoyaltyRejected('amount', __('Enter the purchase amount such as 15000 or 4500.50.'), 'amount');
        }
        $claim = $this->find($code) ?? throw new LoyaltyRejected('not_found', __('This reward code is not valid.'), 'code');

        if (($replay = $this->redemptionReplay($key, $claim)) !== null) {
            return $replay;
        }

        try {
            return DB::transaction(function () use ($claim, $branch, $actor, $key, $receipt, $receiptKey, $amount, $tenant): LoyaltyRewardRedemption {
                $locked = LoyaltyRewardClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();
                if (($replay = $this->redemptionReplay($key, $locked)) !== null) {
                    return $replay;
                }
                match (true) {
                    $locked->status === ClaimStatus::Redeemed => throw new LoyaltyRejected('redeemed', __('This reward has already been used.'), 'code'),
                    $locked->status === ClaimStatus::Void => throw new LoyaltyRejected('void', __('This reward was cancelled.'), 'code'),
                    $locked->status === ClaimStatus::Expired || $locked->expires_at->isPast() => throw new LoyaltyRejected('expired', __('This reward has expired.'), 'code'),
                    default => null,
                };
                $reward = LoyaltyReward::query()->findOrFail($locked->reward_id);
                if (! DB::table('loyalty_program_branches')->where('program_id', $reward->program_id)->where('branch_id', $branch->id)->exists()) {
                    throw new LoyaltyRejected('branch', __('This branch is not part of the loyalty programme.'), 'branch');
                }

                $redemption = new LoyaltyRewardRedemption;
                $redemption->forceFill([
                    'claim_id' => $locked->id,
                    'branch_id' => $branch->id,
                    'redeemed_by' => $actor->id,
                    'receipt_reference' => $receipt,
                    'receipt_key' => $receiptKey,
                    'purchase_amount' => $amount,
                    'idempotency_key' => $key,
                    'redeemed_at' => now(),
                ])->save();
                $locked->forceFill(['status' => ClaimStatus::Redeemed, 'redeemed_at' => now()])->save();

                $account = LoyaltyAccount::query()->findOrFail($locked->account_id);
                $this->audit->record('loyalty.reward_redeemed', $locked, [
                    'reward' => $reward->name, 'suffix' => $locked->code_suffix, 'branch' => $branch->public_id, 'receipt' => $receipt,
                ], actor: $actor);
                LoyaltyRewardRedeemed::dispatch($tenant->id, $account->id, $account->customer_id, $branch->id, $locked->id, $locked->units_spent);

                return $redemption;
            });
        } catch (UniqueConstraintViolationException) {
            return $this->redemptionReplay($key, $claim)
                ?? throw new LoyaltyRejected('redeemed', __('This reward has already been used.'), 'code');
        }
    }

    /** @throws LoyaltyRejected */
    public function void(LoyaltyRewardClaim $claim, mixed $reason, User $actor): LoyaltyRewardClaim
    {
        $tenant = $this->context->tenantOrFail('void reward');
        if (! $this->access->can($actor, 'loyalty.adjust', $tenant)) {
            throw new LoyaltyRejected('forbidden', __('You are not allowed to cancel rewards.'));
        }
        $reason = LoyaltyInput::reason($reason);

        return $this->settle($claim, [ClaimStatus::Issued], ClaimStatus::Void, $reason, $actor, 'loyalty.reward_voided');
    }

    /** @throws LoyaltyRejected */
    public function reverseRedemption(LoyaltyRewardRedemption $redemption, mixed $reason, User $actor): LoyaltyRewardClaim
    {
        $tenant = $this->context->tenantOrFail('reverse reward redemption');
        $branch = Branch::query()->findOrFail($redemption->branch_id);
        if (! $this->access->can($actor, 'loyalty.adjust', $tenant, $branch)) {
            throw new LoyaltyRejected('forbidden', __('You are not allowed to reverse reward redemptions.'));
        }
        $reason = LoyaltyInput::reason($reason);
        $days = (int) config('loyalty.redemption_reversal_days', 7);
        if ($redemption->redeemed_at->lt(now()->subDays($days))) {
            throw new LoyaltyRejected('too_late', __('Reward redemptions can only be reversed within :days days.', ['days' => $days]));
        }

        $claim = LoyaltyRewardClaim::query()->findOrFail($redemption->claim_id);

        return $this->settle($claim, [ClaimStatus::Redeemed], ClaimStatus::Void, $reason, $actor, 'loyalty.redemption_reversed', $redemption);
    }

    /** Job: an unused voucher past its expiry is refunded. Returns false when nothing changed. */
    public function expire(LoyaltyRewardClaim $claim): bool
    {
        try {
            $this->settle($claim, [ClaimStatus::Issued], ClaimStatus::Expired, null, null, 'loyalty.reward_expired', onlyIfDue: true);

            return true;
        } catch (LoyaltyRejected) {
            return false;
        }
    }

    /** Erasure: every open voucher of a closed account is cancelled without refund. */
    public function voidForClosedAccount(LoyaltyAccount $account): void
    {
        LoyaltyRewardClaim::query()->where('account_id', $account->id)->where('status', ClaimStatus::Issued->value)->lockForUpdate()->get()
            ->each(fn (LoyaltyRewardClaim $claim) => $claim->forceFill(['status' => ClaimStatus::Void, 'voided_at' => now(), 'void_reason' => 'account erased'])->save());
    }

    /**
     * Close a claim with a refund. Lock order customer → reward → account → claim → lots.
     *
     * @param  list<ClaimStatus>  $from
     */
    private function settle(LoyaltyRewardClaim $claim, array $from, ClaimStatus $to, ?string $reason, ?User $actor, string $action, ?LoyaltyRewardRedemption $redemption = null, bool $onlyIfDue = false): LoyaltyRewardClaim
    {
        $accountRow = LoyaltyAccount::query()->findOrFail($claim->account_id);

        return DB::transaction(function () use ($claim, $from, $to, $reason, $actor, $action, $redemption, $onlyIfDue, $accountRow): LoyaltyRewardClaim {
            Customer::query()->whereKey($accountRow->customer_id)->lockForUpdate()->firstOrFail();
            $reward = LoyaltyReward::query()->whereKey($claim->reward_id)->lockForUpdate()->firstOrFail();
            $account = LoyaltyAccount::query()->whereKey($accountRow->id)->lockForUpdate()->firstOrFail();
            $locked = LoyaltyRewardClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, $from, true) || ($onlyIfDue && $locked->expires_at->isFuture())) {
                throw new LoyaltyRejected('status', match ($locked->status) {
                    ClaimStatus::Redeemed => __('This reward has already been used.'),
                    ClaimStatus::Void => __('This reward was cancelled.'),
                    ClaimStatus::Expired => __('This reward has expired.'),
                    ClaimStatus::Issued => __('This reward has not been used yet.'),
                });
            }

            $refund = null;
            if ($account->status === AccountStatus::Active) {
                $claimTx = LoyaltyTransaction::query()->findOrFail($locked->claim_transaction_id);
                $refund = $this->ledger->refund($account, $claimTx, 'refund:claim:'.$locked->id, $actor, $reason);
            }
            $locked->forceFill([
                'status' => $to,
                'refund_transaction_id' => $refund?->id,
            ] + ($to === ClaimStatus::Void ? ['voided_at' => now(), 'voided_by' => $actor?->id, 'void_reason' => $reason] : []))->save();
            if ($reward->claimed_count > 0) {
                $reward->forceFill(['claimed_count' => $reward->claimed_count - 1])->save();
            }
            if ($redemption !== null) {
                $lockedRedemption = LoyaltyRewardRedemption::query()->whereKey($redemption->id)->lockForUpdate()->firstOrFail();
                $lockedRedemption->forceFill(['reversed_at' => now(), 'reversed_by' => $actor?->id, 'reversal_reason' => $reason])->save();
            }

            $this->audit->record($action, $locked, [
                'reward' => $reward->name, 'suffix' => $locked->code_suffix, 'units' => $locked->units_spent, 'refunded' => $refund !== null, 'reason' => $reason,
            ], actor: $actor);

            return $locked;
        });
    }

    /** @phpstan-impure Reads rows that another request may have written. */
    private function claimReplay(string $key, Customer $customer, LoyaltyReward $reward): ?ClaimResult
    {
        $existing = LoyaltyRewardClaim::query()->where('idempotency_key', $key)->first();
        if ($existing === null) {
            return null;
        }
        $account = LoyaltyAccount::query()->find($existing->account_id);
        if ($existing->reward_id !== $reward->id || $account?->customer_id !== $customer->id) {
            throw new LoyaltyRejected('idempotency', __('This page was open too long or was already used. Please try again.'));
        }

        return new ClaimResult($existing, true);
    }

    /** @phpstan-impure Reads rows that another request may have written. */
    private function redemptionReplay(string $key, LoyaltyRewardClaim $claim): ?LoyaltyRewardRedemption
    {
        $existing = LoyaltyRewardRedemption::query()->where('idempotency_key', $key)->first();
        if ($existing === null) {
            return null;
        }
        if ($existing->claim_id !== $claim->id) {
            throw new LoyaltyRejected('idempotency', __('This request was already used for another reward. Reload the page and try again.'));
        }

        return $existing;
    }
}
