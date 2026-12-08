<?php

namespace App\Services\Loyalty;

use App\DTOs\Customer\VisitResult;
use App\DTOs\Loyalty\EarningResult;
use App\Enums\Customer\CustomerStatus;
use App\Enums\Loyalty\AccountStatus;
use App\Enums\Loyalty\ProgramStatus;
use App\Enums\Loyalty\ProgramType;
use App\Enums\Loyalty\TransactionType;
use App\Events\Loyalty\LoyaltyPointsEarned;
use App\Exceptions\Customer\CustomerRejected;
use App\Exceptions\Loyalty\LoyaltyRejected;
use App\Models\Campaign\CouponRedemption;
use App\Models\Customer\Customer;
use App\Models\Customer\CustomerVisit;
use App\Models\Loyalty\LoyaltyAccount;
use App\Models\Loyalty\LoyaltyPointLot;
use App\Models\Loyalty\LoyaltyProgram;
use App\Models\Loyalty\LoyaltyTransaction;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Services\Audit\AuditService;
use App\Services\Billing\FeatureAccessService;
use App\Services\Campaign\CampaignEligibilityService;
use App\Services\Customer\CustomerVisitService;
use App\Support\Money;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * SRS §10 LoyaltyEarningService: award(account, purchase) (ADR-0020 §3–6, §9, §14).
 *
 * - Units come only from staff-verified visits (Phase 09 customer_visits): the award form
 *   records the visit, and every recorded visit at a programme branch earns inside the visit's
 *   own transaction (also visits created by a voucher redemption). One earning per visit
 *   (idempotency key earn:visit:{id}); duplicate receipts are refused by the visit itself.
 * - Points = floor(amount paid ÷ spend unit) × rate, in whole units (amount paid = purchase
 *   minus the voucher discount); nothing below the minimum spend. Stamps: rate per qualifying
 *   visit, at most `loyalty.stamps_per_branch_per_day` per customer, branch and local day.
 * - Welcome bonus once, at the first earning; birthday bonus once per birthday window, at an
 *   earning visit (Phase 09 birthday rules).
 * - A reversed visit reverses its earning and bonuses, from the lot it created first; if the
 *   units were already spent the reversal is refused, so balances never go negative.
 * - Adjustments: loyalty.adjust, a reason, at most `loyalty.max_adjustment` units; credits get
 *   a lot with the programme's expiry.
 *
 * Lock order: customer → account → lots (the visit already holds the customer).
 */
class LoyaltyEarningService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantAccessService $access,
        private readonly AuditService $audit,
        private readonly FeatureAccessService $features,
        private readonly LoyaltyLedgerService $ledger,
        private readonly CampaignEligibilityService $eligibility,
    ) {}

    /** The live programme, when it lets customers earn now (active, on the plan). */
    public function earningProgram(Tenant $tenant): ?LoyaltyProgram
    {
        $program = LoyaltyProgram::query()->where('status', ProgramStatus::Active->value)->first();

        return $program !== null && $this->features->enabled($tenant, $program->program_type->feature()) ? $program : null;
    }

    /**
     * Staff award form (SRS POST /loyalty/award): records the verified visit, which earns.
     *
     * @param  array{receipt?: mixed, amount?: mixed, idempotency_key?: mixed}  $purchase
     * @return array{visit: VisitResult, earning: EarningResult}
     *
     * @throws CustomerRejected|LoyaltyRejected
     */
    public function award(Customer $customer, Branch $branch, array $purchase, User $actor): array
    {
        $tenant = $this->context->tenantOrFail('award loyalty');
        if ($branch->tenant_id !== $tenant->id || ! $this->access->can($actor, 'loyalty.award', $tenant, $branch)) {
            throw new LoyaltyRejected('forbidden', __('You are not allowed to award at this branch.'), 'branch');
        }
        $program = $this->earningProgram($tenant);
        if ($program === null) {
            throw new LoyaltyRejected('no_program', __('There is no active loyalty programme.'));
        }
        if (! $program->includesBranch($branch->id)) {
            throw new LoyaltyRejected('branch', __('This branch is not part of the loyalty programme.'), 'branch');
        }

        $visit = app(CustomerVisitService::class)->record($customer, $branch, $purchase, $actor, 'loyalty.award');

        return ['visit' => $visit, 'earning' => $this->earnedForVisit($visit->visit, $program)];
    }

    /**
     * Inside the visit's transaction, with the customer row locked. Never throws for "nothing to
     * earn": the result says why.
     */
    public function earnForVisit(CustomerVisit $visit, Customer $customer, ?User $actor): EarningResult
    {
        $tenant = $this->context->tenantOrFail('earn loyalty');
        $program = LoyaltyProgram::query()->whereIn('status', [ProgramStatus::Active->value, ProgramStatus::Paused->value])->first();
        if ($program === null) {
            return $this->nothing(null, 'no_program');
        }
        if ($program->status === ProgramStatus::Paused || ! $this->features->enabled($tenant, $program->program_type->feature())) {
            return $this->nothing($program, 'paused');
        }
        if (! $program->includesBranch($visit->branch_id)) {
            return $this->nothing($program, 'branch');
        }
        if ($customer->status !== CustomerStatus::Active) {
            return $this->nothing($program, 'customer');
        }

        $paid = $this->amountPaid($visit);
        if ($program->min_spend !== null && Money::compare($paid, (string) $program->min_spend) < 0) {
            return $this->nothing($program, 'min_spend');
        }
        $account = $this->enrol($customer, $program, lock: true);
        if ($account->status !== AccountStatus::Active) {
            return $this->nothing($program, 'closed');
        }

        $unit = $program->unit();
        if ($program->program_type === ProgramType::Points) {
            $units = intdiv(Money::toCents($paid), Money::toCents((string) $program->spend_unit)) * $program->earning_rate;
        } else {
            $units = $this->stampsToday($account, $visit, $tenant) >= (int) config('loyalty.stamps_per_branch_per_day', 1) ? 0 : $program->earning_rate;
            if ($units === 0) {
                return $this->nothing($program, 'daily_limit', $account);
            }
        }
        if ($units === 0) {
            return $this->nothing($program, 'too_small', $account);
        }

        $expires = $program->expiry_days !== null ? now()->addDays($program->expiry_days) : null;
        $earn = $this->ledger->credit($account, TransactionType::Earn, $unit, $units, LoyaltyTransaction::SOURCE_VISIT, $visit->id,
            'earn:visit:'.$visit->id, $visit->branch_id, $actor, null, $expires);

        $bonus = 0;
        if ($program->welcome_bonus > 0 && $account->welcome_bonus_at === null) {
            $this->ledger->credit($account, TransactionType::Bonus, $unit, $program->welcome_bonus, LoyaltyTransaction::SOURCE_VISIT, $visit->id,
                'bonus:welcome:visit:'.$visit->id, $visit->branch_id, $actor, 'welcome', $expires);
            $account->forceFill(['welcome_bonus_at' => now()])->save();
            $bonus += $program->welcome_bonus;
        }
        if ($program->birthday_bonus > 0 && ($year = $this->birthdayYear($customer, $tenant)) !== null && $account->birthday_bonus_year !== $year) {
            $this->ledger->credit($account, TransactionType::Bonus, $unit, $program->birthday_bonus, LoyaltyTransaction::SOURCE_VISIT, $visit->id,
                'bonus:birthday:visit:'.$visit->id, $visit->branch_id, $actor, 'birthday', $expires);
            $account->forceFill(['birthday_bonus_year' => $year])->save();
            $bonus += $program->birthday_bonus;
        }

        $this->audit->record('loyalty.earned', $account, [
            'visit' => $visit->public_id, 'units' => $units, 'bonus' => $bonus, 'unit' => $unit->value, 'balance' => $account->balance($unit),
        ], actor: $actor);
        LoyaltyPointsEarned::dispatch($tenant->id, $account->id, $customer->id, $visit->branch_id, $earn->id, $units + $bonus);

        return new EarningResult($account, $unit, $units, $bonus);
    }

    /** What a visit earned (for the award form and replays). */
    public function earnedForVisit(CustomerVisit $visit, ?LoyaltyProgram $program = null): EarningResult
    {
        $rows = LoyaltyTransaction::query()->where('source_type', LoyaltyTransaction::SOURCE_VISIT)->where('source_id', $visit->id)
            ->whereIn('transaction_type', [TransactionType::Earn->value, TransactionType::Bonus->value])->get();
        $program ??= LoyaltyProgram::query()->whereIn('status', [ProgramStatus::Active->value, ProgramStatus::Paused->value])->first();
        $unit = $rows->first()?->unit_type ?? $program?->unit() ?? ProgramType::Points->unit();
        $account = $rows->first() !== null ? LoyaltyAccount::query()->find($rows->first()->account_id) : null;

        return new EarningResult(
            $account,
            $unit,
            (int) $rows->where('transaction_type', TransactionType::Earn)->sum('amount'),
            (int) $rows->where('transaction_type', TransactionType::Bonus)->sum('amount'),
            $rows->isEmpty() ? 'none' : null,
        );
    }

    /**
     * Inside CustomerVisitService::reverse(), with the customer and visit locked: take back what
     * the visit earned (ADR-0020 §9).
     *
     * @throws LoyaltyRejected the units were already spent
     */
    public function reverseForVisit(CustomerVisit $visit, User $actor): int
    {
        $earned = LoyaltyTransaction::query()->where('source_type', LoyaltyTransaction::SOURCE_VISIT)->where('source_id', $visit->id)
            ->whereIn('transaction_type', [TransactionType::Earn->value, TransactionType::Bonus->value])
            ->whereNotIn('id', LoyaltyTransaction::query()->select('reverses_id')->whereNotNull('reverses_id'))
            ->orderBy('id')->get();
        if ($earned->isEmpty()) {
            return 0;
        }

        $account = LoyaltyAccount::query()->whereKey($earned->first()->account_id)->lockForUpdate()->firstOrFail();
        $total = 0;
        foreach ($earned as $credit) {
            $lot = LoyaltyPointLot::query()->where('earning_transaction_id', $credit->id)->value('id');
            try {
                $this->ledger->debit($account, TransactionType::Reverse, $credit->unit_type, $credit->amount, LoyaltyTransaction::SOURCE_TRANSACTION,
                    $credit->id, 'reverse:tx:'.$credit->id, $visit->branch_id, $actor, $visit->reversal_reason, $credit->id, $lot !== null ? [(int) $lot] : []);
            } catch (LoyaltyRejected) {
                throw new LoyaltyRejected('spent', __('The customer has already used the :unit from this visit. Cancel their reward first or make an adjustment.', ['unit' => mb_strtolower($credit->unit_type->label())]));
            }
            if (str_starts_with($credit->idempotency_key, 'bonus:welcome:')) {
                $account->forceFill(['welcome_bonus_at' => null])->save();
            } elseif (str_starts_with($credit->idempotency_key, 'bonus:birthday:')) {
                $account->forceFill(['birthday_bonus_year' => null])->save();
            }
            $total += $credit->amount;
        }
        $this->audit->record('loyalty.visit_reversed', $account, ['visit' => $visit->public_id, 'units' => $total], actor: $actor);

        return $total;
    }

    /**
     * Staff correction (SRS POST /loyalty/adjust).
     *
     * @throws LoyaltyRejected
     */
    public function adjust(LoyaltyAccount $account, mixed $units, mixed $reason, mixed $key, User $actor): LoyaltyTransaction
    {
        $tenant = $this->context->tenantOrFail('adjust loyalty');
        if (! $this->access->can($actor, 'loyalty.adjust', $tenant)) {
            throw new LoyaltyRejected('forbidden', __('You are not allowed to adjust balances.'));
        }
        $raw = trim((string) $units);
        $max = (int) config('loyalty.max_adjustment', 100000);
        if (preg_match('/^[+-]?\d{1,9}$/', $raw) !== 1 || (int) $raw === 0 || abs((int) $raw) > $max) {
            throw new LoyaltyRejected('invalid', __('Enter a whole number from -:max to :max, not 0.', ['max' => number_format($max)]), 'units');
        }
        $delta = (int) $raw;
        $reason = LoyaltyInput::reason($reason);
        $key = (string) $key;
        if (preg_match('/^[A-Za-z0-9\-]{16,64}$/', $key) !== 1) {
            throw new LoyaltyRejected('idempotency', __('The request is missing its identifier. Reload the page and try again.'));
        }
        $key = 'adjust:'.$key;

        return DB::transaction(function () use ($account, $delta, $reason, $key, $actor): LoyaltyTransaction {
            Customer::query()->whereKey($account->customer_id)->lockForUpdate()->firstOrFail();
            $locked = LoyaltyAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
            if (($existing = $this->ledger->findByKey($key)) !== null) {
                if ($existing->account_id !== $locked->id || $existing->amount !== $delta) {
                    throw new LoyaltyRejected('idempotency', __('This request was already used. Reload the page and try again.'));
                }

                return $existing;
            }
            if ($locked->status !== AccountStatus::Active) {
                throw new LoyaltyRejected('closed', __('This loyalty account is closed.'));
            }
            $program = LoyaltyProgram::query()->findOrFail($locked->program_id);
            $unit = $program->unit();

            if ($delta > 0) {
                $tx = $this->ledger->credit($locked, TransactionType::Adjust, $unit, $delta, LoyaltyTransaction::SOURCE_ADJUSTMENT, null, $key, null, $actor, $reason,
                    $program->expiry_days !== null ? now()->addDays($program->expiry_days) : null);
            } else {
                try {
                    $tx = $this->ledger->debit($locked, TransactionType::Adjust, $unit, -$delta, LoyaltyTransaction::SOURCE_ADJUSTMENT, null, $key, null, $actor, $reason);
                } catch (LoyaltyRejected) {
                    throw new LoyaltyRejected('insufficient', __('The balance is only :units; it cannot go below zero.', ['units' => $unit->format($this->ledger->available($locked, $unit))]), 'units');
                }
            }
            $this->audit->record('loyalty.adjusted', $locked, ['units' => $delta, 'unit' => $unit->value, 'reason' => $reason, 'balance' => $locked->balance($unit)], actor: $actor);

            return $tx;
        });
    }

    /**
     * The member's account in the programme, created when missing (caller holds the customer
     * lock, so a customer joins once; the unique key is the last line of defence).
     */
    public function enrol(Customer $customer, LoyaltyProgram $program, bool $lock = false): LoyaltyAccount
    {
        $query = LoyaltyAccount::query()->where('customer_id', $customer->id)->where('program_id', $program->id);
        $existing = $lock ? $query->lockForUpdate()->first() : $query->first();
        if ($existing !== null) {
            return $existing;
        }

        do {
            $number = (string) random_int(10000000, 99999999);
        } while (LoyaltyAccount::query()->where('membership_number', $number)->exists());

        $account = new LoyaltyAccount;
        $account->forceFill([
            'customer_id' => $customer->id,
            'program_id' => $program->id,
            'membership_number' => $number,
            'status' => AccountStatus::Active,
            'enrolled_at' => now(),
            'last_activity_at' => now(),
        ])->save();
        $this->audit->record('loyalty.enrolled', $account, ['program' => $program->public_id, 'number' => $number], actorType: 'customer', actorId: $customer->id);

        return LoyaltyAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Join from the portal (decision 3): verified, active customers of a live programme.
     *
     * @throws LoyaltyRejected
     */
    public function join(Customer $customer): LoyaltyAccount
    {
        $tenant = $this->context->tenantOrFail('join loyalty');
        $program = LoyaltyProgram::query()->whereIn('status', [ProgramStatus::Active->value, ProgramStatus::Paused->value])->first();
        if ($program === null || ! $this->features->enabled($tenant, $program->program_type->feature())) {
            throw new LoyaltyRejected('no_program', __('This restaurant has no loyalty programme at the moment.'));
        }

        return DB::transaction(function () use ($customer, $program): LoyaltyAccount {
            $locked = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== CustomerStatus::Active) {
                throw new LoyaltyRejected('customer', __('This account cannot be used. Please speak to the restaurant.'));
            }

            return $this->enrol($locked, $program, lock: true);
        });
    }

    /** Amount paid at the visit: purchase minus the voucher discount of a redemption. */
    private function amountPaid(CustomerVisit $visit): string
    {
        $paid = (string) $visit->purchase_amount;
        if ($visit->coupon_redemption_id !== null) {
            $discount = (string) CouponRedemption::query()->whereKey($visit->coupon_redemption_id)->value('discount_amount');
            $paid = Money::compare($discount, $paid) >= 0 ? '0.00' : Money::subtract($paid, $discount);
        }

        return $paid;
    }

    private function stampsToday(LoyaltyAccount $account, CustomerVisit $visit, Tenant $tenant): int
    {
        $start = CarbonImmutable::now($tenant->timezone)->startOfDay()->utc();

        return LoyaltyTransaction::query()->where('account_id', $account->id)->where('transaction_type', TransactionType::Earn->value)
            ->where('branch_id', $visit->branch_id)->where('occurred_at', '>=', $start)
            ->whereNotIn('id', LoyaltyTransaction::query()->select('reverses_id')->whereNotNull('reverses_id'))
            ->count();
    }

    /** Year of the birthday whose window is now, or null (Phase 09 birthday rules). */
    private function birthdayYear(Customer $customer, Tenant $tenant): ?int
    {
        $start = $this->eligibility->birthdayWindowStart($customer, $tenant, now());
        if ($start === null) {
            return null;
        }

        return CarbonImmutable::instance($start)->setTimezone($tenant->timezone)->addDays((int) config('customers.offers.birthday_window_days', 7))->year;
    }

    private function nothing(?LoyaltyProgram $program, string $reason, ?LoyaltyAccount $account = null): EarningResult
    {
        return new EarningResult($account, $program?->unit() ?? ProgramType::Points->unit(), 0, 0, $reason);
    }
}
