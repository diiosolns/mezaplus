<?php

namespace App\Services\Customer;

use App\DTOs\Customer\VisitResult;
use App\Enums\Customer\CustomerStatus;
use App\Enums\Customer\CustomerVisitStatus;
use App\Enums\Customer\VisitSource;
use App\Enums\Tenancy\BranchStatus;
use App\Events\Customer\CustomerVisitRecorded;
use App\Exceptions\Campaign\CampaignRuleViolation;
use App\Exceptions\Customer\CustomerRejected;
use App\Exceptions\Loyalty\LoyaltyRejected;
use App\Models\Campaign\CouponRedemption;
use App\Models\Customer\Customer;
use App\Models\Customer\CustomerVisit;
use App\Models\Tenancy\Branch;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Services\Audit\AuditService;
use App\Services\Campaign\CampaignInput;
use App\Services\Loyalty\LoyaltyEarningService;
use App\Support\Money;
use App\Support\Receipt;
use App\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Staff-verified visits (SRS §06 earning, §07.7 customer_visits, ADR-0019 §11).
 *
 * A visit is a purchase that a staff member with visits.record confirms at a branch in their
 * scope: the customer (found by the visit code they show, or by staff who can see customers),
 * the receipt reference and the amount. QR scans and page views are never visits.
 *
 * - One recorded visit per receipt per branch (unique key on the active receipt; a reversed
 *   visit frees it for a corrected one). The receipt is checked under the customer row lock
 *   and the unique key is the last line of defence.
 * - Idempotency: the same key for the same customer, branch and receipt replays the first
 *   result; the same key with anything else is refused.
 * - A voucher redemption by a verified customer records the visit inside the redemption's
 *   transaction (recordForRedemption); if the receipt already has a visit it is not counted
 *   twice.
 * - Reversal by customers.manage within `visits.reversal_days`, with a reason.
 * - Loyalty (Phase 10, ADR-0020 §4, §9): a recorded visit earns inside its own transaction
 *   (LoyaltyEarningService::earnForVisit), and a reversal takes the earning back; a reversal
 *   is refused when the customer already spent those units. The award form records visits
 *   with loyalty.award instead of visits.record.
 *
 * Lock order: customer → receipt's visits → loyalty account → lots (after campaign → limits →
 * coupon when called from a redemption), the same as voucher claims (campaign → limits →
 * customer).
 */
class CustomerVisitService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantAccessService $access,
        private readonly AuditService $audit,
    ) {}

    /**
     * @param  array{receipt?: mixed, amount?: mixed, idempotency_key?: mixed}  $purchase
     *
     * @throws CustomerRejected
     */
    public function record(Customer $customer, Branch $branch, array $purchase, User $actor, string $permission = 'visits.record'): VisitResult
    {
        $tenant = $this->context->tenantOrFail('record visit');
        if (! in_array($permission, ['visits.record', 'loyalty.award'], true)
            || $branch->tenant_id !== $tenant->id || ! $this->access->can($actor, $permission, $tenant, $branch)) {
            throw new CustomerRejected('forbidden', __('You are not allowed to record visits at this branch.'), 'branch');
        }
        if ($branch->status !== BranchStatus::Active) {
            throw new CustomerRejected('branch', __('This branch is not active.'), 'branch');
        }

        $key = (string) ($purchase['idempotency_key'] ?? '');
        if (preg_match('/^[A-Za-z0-9\-]{16,64}$/', $key) !== 1) {
            throw new CustomerRejected('idempotency', __('The request is missing its identifier. Reload the page and try again.'));
        }
        [$receipt, $receiptKey] = Receipt::normalise($purchase['receipt'] ?? null)
            ?? throw new CustomerRejected('receipt', __('Enter the receipt number (letters, digits, spaces and - / # . only).'), 'receipt');
        $amount = self::amount($purchase['amount'] ?? null);

        if (($replay = $this->replay($key, $customer, $branch, $receiptKey)) !== null) {
            return $replay;
        }

        try {
            return DB::transaction(function () use ($customer, $branch, $actor, $key, $receipt, $receiptKey, $amount): VisitResult {
                $locked = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== CustomerStatus::Active) {
                    throw new CustomerRejected('customer', __('This customer cannot collect visits.'));
                }
                if (($replay = $this->replay($key, $locked, $branch, $receiptKey)) !== null) {
                    return $replay;
                }
                if ($this->receiptVisit($branch, $receiptKey) !== null) {
                    throw new CustomerRejected('duplicate_receipt', __('A visit has already been recorded for this receipt at this branch.'), 'receipt');
                }

                $visit = $this->create($locked, $branch, $actor, $receipt, $receiptKey, $amount, $key, VisitSource::Staff, null);

                return new VisitResult($visit, false);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            if (($replay = $this->replay($key, $customer, $branch, $receiptKey)) !== null) {
                return $replay;
            }

            throw new CustomerRejected('duplicate_receipt', __('A visit has already been recorded for this receipt at this branch.'), 'receipt');
        }
    }

    /**
     * Inside CouponRedemptionService::redeem()'s transaction: a redemption by a verified customer
     * is a verified visit, unless the receipt already has one (then nothing is added).
     */
    public function recordForRedemption(CouponRedemption $redemption, User $actor): ?CustomerVisit
    {
        if ($redemption->customer_id === null) {
            return null;
        }
        $customer = Customer::query()->whereKey($redemption->customer_id)->lockForUpdate()->first();
        $branch = Branch::query()->find($redemption->branch_id);
        if ($customer === null || $customer->status !== CustomerStatus::Active || $branch === null
            || $this->receiptVisit($branch, $redemption->receipt_key) !== null) {
            return null;
        }

        return $this->create($customer, $branch, $actor, $redemption->receipt_reference, $redemption->receipt_key,
            (string) $redemption->purchase_amount, 'redemption-'.$redemption->public_id, VisitSource::Redemption, $redemption->id);
    }

    /** @throws CustomerRejected */
    public function reverse(CustomerVisit $visit, string $reason, User $actor): CustomerVisit
    {
        $tenant = $this->context->tenantOrFail('reverse visit');
        $branch = Branch::query()->findOrFail($visit->branch_id);
        if (! $this->access->can($actor, 'customers.manage', $tenant, $branch)) {
            throw new CustomerRejected('forbidden', __('You are not allowed to reverse visits at this branch.'));
        }
        $reason = trim(preg_replace('/\s+/u', ' ', $reason) ?? '');
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new CustomerRejected('reason', __('Give a reason of 5 to 255 characters.'), 'reason');
        }

        return DB::transaction(function () use ($visit, $reason, $actor): CustomerVisit {
            Customer::query()->whereKey($visit->customer_id)->lockForUpdate()->firstOrFail();
            $locked = CustomerVisit::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === CustomerVisitStatus::Reversed) {
                throw new CustomerRejected('reversed', __('This visit has already been reversed.'));
            }
            $days = (int) config('customers.visits.reversal_days', 7);
            if ($locked->visited_at->lt(now()->subDays($days))) {
                throw new CustomerRejected('too_late', __('Visits can only be reversed within :days days.', ['days' => $days]));
            }

            $locked->forceFill([
                'status' => CustomerVisitStatus::Reversed,
                'reversed_at' => now(),
                'reversed_by' => $actor->id,
                'reversal_reason' => $reason,
            ])->save();
            try {
                app(LoyaltyEarningService::class)->reverseForVisit($locked, $actor);
            } catch (LoyaltyRejected $e) {
                throw new CustomerRejected('loyalty_spent', $e->getMessage());
            }
            $this->audit->record('customer.visit_reversed', $locked, [
                'customer' => $locked->customer?->public_id, 'receipt' => $locked->receipt_reference, 'reason' => $reason,
            ], actor: $actor);

            return $locked;
        });
    }

    /** Recorded (not reversed) visits of the customer, optionally before a moment. */
    public function countVisits(Customer $customer): int
    {
        return CustomerVisit::query()->where('customer_id', $customer->id)->where('status', CustomerVisitStatus::Recorded->value)->count();
    }

    private function create(Customer $customer, Branch $branch, User $actor, string $receipt, string $receiptKey, string $amount, string $key, VisitSource $source, ?int $redemptionId): CustomerVisit
    {
        $visit = new CustomerVisit;
        $visit->forceFill([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'verified_by' => $actor->id,
            'receipt_reference' => $receipt,
            'receipt_key' => $receiptKey,
            'purchase_amount' => $amount,
            'source' => $source,
            'coupon_redemption_id' => $redemptionId,
            'idempotency_key' => $key,
            'status' => CustomerVisitStatus::Recorded,
            'visited_at' => now(),
        ])->save();
        $customer->forceFill(['last_seen_at' => now()])->save();

        $this->audit->record('customer.visit_recorded', $visit, [
            'customer' => $customer->public_id, 'branch' => $branch->public_id, 'receipt' => $receipt,
            'amount' => $amount, 'source' => $source->value,
        ], actor: $actor);
        CustomerVisitRecorded::dispatch($customer->tenant_id, $visit->id, $customer->id, $branch->id);
        app(LoyaltyEarningService::class)->earnForVisit($visit, $customer, $actor);

        return $visit;
    }

    /** The recorded visit holding this receipt at the branch, read FOR UPDATE (serialises the receipt). */
    private function receiptVisit(Branch $branch, string $receiptKey): ?CustomerVisit
    {
        return CustomerVisit::query()->where('branch_id', $branch->id)->where('active_receipt_key', $receiptKey)->lockForUpdate()->first();
    }

    /** @phpstan-impure Reads rows that another request may have written. */
    private function replay(string $key, Customer $customer, Branch $branch, string $receiptKey): ?VisitResult
    {
        $existing = CustomerVisit::query()->where('idempotency_key', $key)->first();
        if ($existing === null) {
            return null;
        }
        if ($existing->customer_id !== $customer->id || $existing->branch_id !== $branch->id || $existing->receipt_key !== $receiptKey) {
            throw new CustomerRejected('idempotency', __('This request was already used for another visit. Reload the page and try again.'));
        }

        return new VisitResult($existing, true);
    }

    private static function amount(mixed $value): string
    {
        try {
            $amount = CampaignInput::amount($value, 'amount', true);
        } catch (CampaignRuleViolation) {
            throw new CustomerRejected('amount', __('Enter the purchase amount such as 15000 or 4500.50.'), 'amount');
        }
        if ($amount === null || Money::compare($amount, '0.00') <= 0) {
            throw new CustomerRejected('amount', __('Enter the purchase amount such as 15000 or 4500.50.'), 'amount');
        }

        return $amount;
    }
}
