<?php

namespace App\Services\Customer;

use App\Enums\Customer\CustomerStatus;
use App\Enums\Loyalty\AccountStatus;
use App\Exceptions\Customer\CustomerRejected;
use App\Models\Campaign\Coupon;
use App\Models\Customer\Customer;
use App\Models\Customer\CustomerConsent;
use App\Models\Customer\CustomerVerificationChallenge;
use App\Models\Customer\CustomerVisit;
use App\Models\Feedback\CustomerFeedback;
use App\Models\Loyalty\LoyaltyAccount;
use App\Models\Loyalty\LoyaltyRewardClaim;
use App\Models\Loyalty\LoyaltyTransaction;
use App\Models\Notification\NotificationLog;
use App\Models\Qr\VisitorSession;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Services\Audit\AuditService;
use App\Services\Loyalty\LoyaltyLedgerService;
use App\Services\Loyalty\LoyaltyRewardService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Data rights and retention (SRS §12 privacy, ADR-0019 §8).
 *
 * - export(): everything the restaurant holds about the customer, as data (no codes, no
 *   hashes), for the customer themselves or staff with customers.export.
 * - erase(): removes the person for good while keeping the restaurant's records consistent:
 *   name, phone, email, birthday and visit code are emptied, consents withdrawn, sessions
 *   ended, pending codes deleted, the browser link removed and the masked address dropped
 *   from notification logs. Vouchers, visits and events keep pointing at the erased row (no
 *   longer a person), so totals and the voucher audit trail stay correct.
 * - eraseInactive(): retention, customers with no activity for `retention.inactive_months`.
 */
class CustomerPrivacyService
{
    public const BY_CUSTOMER = 'customer';

    public const BY_STAFF = 'staff';

    public const BY_RETENTION = 'retention';

    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantAccessService $access,
        private readonly AuditService $audit,
        private readonly CustomerSessionService $sessions,
    ) {}

    /** @return array<string, mixed> */
    public function export(Customer $customer, ?User $actor = null): array
    {
        $tenant = $this->context->tenantOrFail('export customer');
        if ($actor !== null && ! $this->access->can($actor, 'customers.export', $tenant)) {
            throw new CustomerRejected('forbidden', __('You are not allowed to do this.'));
        }

        $date = fn ($value): ?string => $value?->utc()->toIso8601String();
        $data = [
            'restaurant' => $tenant->name,
            'exported_at' => now()->utc()->toIso8601String(),
            'customer' => [
                'id' => $customer->public_id,
                'name' => $customer->name,
                'phone' => $customer->phone(),
                'phone_verified_at' => $date($customer->phone_verified_at),
                'email' => $customer->email(),
                'email_verified_at' => $date($customer->email_verified_at),
                'birthday' => $customer->hasBirthday() ? sprintf('--%02d-%02d', $customer->birth_month, $customer->birth_day) : null,
                'status' => $customer->status->value,
                'registered_at' => $date($customer->registered_at),
                'last_seen_at' => $date($customer->last_seen_at),
            ],
            'consents' => CustomerConsent::query()->where('customer_id', $customer->id)->orderBy('id')->get()
                ->map(fn (CustomerConsent $c): array => [
                    'type' => $c->consent_type->value, 'policy_version' => $c->policy_version, 'source' => $c->source,
                    'granted_at' => $date($c->granted_at), 'withdrawn_at' => $date($c->revoked_at),
                ])->all(),
            'visits' => CustomerVisit::query()->where('customer_id', $customer->id)->with('branch')->orderBy('id')->get()
                ->map(fn (CustomerVisit $v): array => [
                    'branch' => $v->branch?->name, 'receipt' => $v->receipt_reference, 'amount' => (string) $v->purchase_amount,
                    'visited_at' => $date($v->visited_at), 'status' => $v->status->value,
                ])->all(),
            'vouchers' => Coupon::query()->where('customer_id', $customer->id)->with('campaign')->orderBy('id')->get()
                ->map(fn (Coupon $c): array => [
                    'offer' => $c->campaign?->title, 'status' => $c->effectiveStatus()->value, 'claimed_at' => $date($c->claimed_at),
                    'expires_at' => $date($c->expires_at), 'redeemed_at' => $date($c->redeemed_at),
                ])->all(),
            // Loyalty (ADR-0020 §18): accounts, the full ledger and reward vouchers (codes excluded).
            'loyalty' => LoyaltyAccount::query()->where('customer_id', $customer->id)->with('program')->orderBy('id')->get()
                ->map(fn (LoyaltyAccount $a): array => [
                    'programme' => $a->program?->name, 'membership_number' => $a->membership_number, 'status' => $a->status->value,
                    'points' => $a->points_balance, 'stamps' => $a->stamps_balance, 'joined_at' => $date($a->enrolled_at),
                    'history' => LoyaltyTransaction::query()->where('account_id', $a->id)->orderBy('id')->get()
                        ->map(fn (LoyaltyTransaction $t): array => [
                            'type' => $t->transaction_type->value, 'unit' => $t->unit_type->value, 'amount' => $t->amount,
                            'balance_after' => $t->balance_after, 'at' => $date($t->occurred_at),
                        ])->all(),
                    'rewards' => LoyaltyRewardClaim::query()->where('account_id', $a->id)->with('reward')->orderBy('id')->get()
                        ->map(fn (LoyaltyRewardClaim $c): array => [
                            'reward' => $c->reward?->name, 'units' => $c->units_spent, 'status' => $c->status->value,
                            'claimed_at' => $date($c->claimed_at), 'expires_at' => $date($c->expires_at), 'redeemed_at' => $date($c->redeemed_at),
                        ])->all(),
                ])->all(),
            // Feedback (ADR-0021 §9): what the customer wrote and the restaurant's replies.
            'feedback' => CustomerFeedback::query()->where('customer_id', $customer->id)->with(['branch', 'responses'])->orderBy('id')->get()
                ->map(fn (CustomerFeedback $f): array => [
                    'branch' => $f->branch?->name, 'rating' => $f->rating, 'comment' => $f->comment, 'submitted_at' => $date($f->submitted_at),
                    'replies' => $f->responses->map(fn ($r): array => ['reply' => $r->response, 'at' => $date($r->created_at)])->all(),
                ])->all(),
        ];

        $this->audit->record('customer.exported', $customer, ['by' => $actor !== null ? self::BY_STAFF : self::BY_CUSTOMER],
            actor: $actor, actorType: $actor !== null ? 'user' : 'customer', actorId: $actor === null ? $customer->id : null);

        return $data;
    }

    /** @throws CustomerRejected */
    public function erase(Customer $customer, string $by, ?User $actor = null): Customer
    {
        $tenant = $this->context->tenantOrFail('erase customer');
        if ($by === self::BY_STAFF && ($actor === null || ! $this->access->can($actor, 'customers.manage', $tenant))) {
            throw new CustomerRejected('forbidden', __('You are not allowed to do this.'));
        }

        return DB::transaction(function () use ($customer, $by, $actor): Customer {
            $locked = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === CustomerStatus::Erased) {
                return $locked;
            }
            $now = now();
            $hashes = array_filter([$locked->phone_hash, $locked->email_hash]);

            $locked->forceFill([
                'name' => null,
                'phone_hash' => null, 'phone_ciphertext' => null, 'phone_verified_at' => null,
                'email_hash' => null, 'email_ciphertext' => null, 'email_verified_at' => null,
                'birth_month' => null, 'birth_day' => null, 'birthday_set_at' => null,
                'visit_code_hash' => null, 'visit_code_expires_at' => null,
                'status' => CustomerStatus::Erased,
                'erased_at' => $now,
            ])->save();

            CustomerConsent::query()->where('customer_id', $locked->id)->whereNull('revoked_at')->update(['revoked_at' => $now, 'updated_at' => $now]);
            $this->sessions->endAll($locked);
            CustomerVerificationChallenge::query()->where(fn ($q) => $q->where('customer_id', $locked->id)->orWhereIn('destination_hash', $hashes))->delete();
            VisitorSession::query()->where('customer_id', $locked->id)->update(['customer_id' => null]);
            // Loyalty (ADR-0020 §18): open reward vouchers cancelled, balance forfeited through the
            // ledger (it stays append-only), account closed. Lock order customer → account.
            foreach (LoyaltyAccount::query()->where('customer_id', $locked->id)->where('status', AccountStatus::Active->value)->orderBy('id')->lockForUpdate()->get() as $account) {
                app(LoyaltyRewardService::class)->voidForClosedAccount($account);
                app(LoyaltyLedgerService::class)->forfeit($account, $actor);
                $account->forceFill(['status' => AccountStatus::Closed, 'closed_at' => $now])->save();
            }
            // Feedback (ADR-0021 §21): the rating stays for the reports, the comment is emptied.
            CustomerFeedback::query()->where('customer_id', $locked->id)->update([
                'comment' => null, 'comment_erased_at' => $now, 'wants_reply' => false, 'updated_at' => $now,
            ]);
            NotificationLog::query()->where('tenant_id', $locked->tenant_id)->where('recipient_type', 'customer')
                ->where('recipient_id', $locked->id)->update(['destination_hint' => null]);

            $this->audit->record('customer.erased', $locked, ['by' => $by], actor: $actor,
                actorType: $by === self::BY_CUSTOMER ? 'customer' : 'user', actorId: $by === self::BY_CUSTOMER ? $locked->id : null);

            return $locked;
        });
    }

    /**
     * Retention: erases this restaurant's customers with no activity (last seen, registered or
     * visited) for the configured number of months. Returns how many were erased.
     */
    public function eraseInactive(): int
    {
        $this->context->tenantOrFail('erase inactive customers');
        $months = config('customers.retention.inactive_months');
        if ($months === null || $months === '' || (int) $months <= 0) {
            return 0;
        }
        $cutoff = now()->subMonths((int) $months);

        $erased = 0;
        Customer::query()->where('status', '!=', CustomerStatus::Erased->value)
            ->where(fn ($q) => $q->where('last_seen_at', '<', $cutoff)->orWhere(fn ($q) => $q->whereNull('last_seen_at')->where('registered_at', '<', $cutoff)))
            ->whereNotExists(fn ($q) => $q->from('customer_visits')->whereColumn('customer_visits.customer_id', 'customers.id')->where('customer_visits.visited_at', '>=', $cutoff))
            ->orderBy('id')->chunkById(200, function ($customers) use (&$erased): void {
                foreach ($customers as $customer) {
                    $this->erase($customer, self::BY_RETENTION);
                    $erased++;
                }
            });

        return $erased;
    }
}
