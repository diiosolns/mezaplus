<?php

namespace App\Http\Controllers\Tenant\Loyalty;

use App\Exceptions\Customer\CustomerRejected;
use App\Exceptions\Loyalty\LoyaltyRejected;
use App\Http\Controllers\Controller;
use App\Models\Customer\Customer;
use App\Models\Loyalty\LoyaltyAccount;
use App\Models\Loyalty\LoyaltyRewardRedemption;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Access\TenantAccessService;
use App\Services\Customer\CustomerService;
use App\Services\Loyalty\LoyaltyEarningService;
use App\Services\Loyalty\LoyaltyRewardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The loyalty counter (SRS POST /loyalty/award, /loyalty/redeem; ADR-0020 §4, §10, §12):
 * pages for staff (Livewire PointsAwardForm and RewardRedeemer) and JSON endpoints for till
 * integrations. Redeeming and reversing stay usable while the subscription is restricted, so
 * reward vouchers already issued are honoured (decision 2); awarding is behind the plan feature
 * and subscription.active. Branch scope and permissions are checked again in the services.
 */
class LoyaltyCounterController extends Controller
{
    public function __construct(
        private readonly LoyaltyEarningService $earning,
        private readonly LoyaltyRewardService $rewards,
        private readonly CustomerService $customers,
        private readonly TenantAccessService $access,
    ) {}

    public function awardPage(Tenant $tenant): View
    {
        return view('tenant.loyalty.award', ['tenant' => $tenant, 'program' => $this->earning->earningProgram($tenant)]);
    }

    public function award(Request $request, Tenant $tenant): JsonResponse
    {
        try {
            $customer = $this->customer($request);
            $result = $this->earning->award($customer, $this->branch($request), [
                'receipt' => $request->input('receipt'),
                'amount' => $request->input('amount'),
                'idempotency_key' => $request->header('Idempotency-Key', (string) $request->input('idempotency_key')),
            ], $request->user());
        } catch (LoyaltyRejected|CustomerRejected $e) {
            return $this->rejected($e->reason, $e->getMessage(), $e->field);
        }

        $earning = $result['earning'];

        return response()->json([
            'visit' => $result['visit']->visit->public_id,
            'replayed' => $result['visit']->replayed,
            'unit' => $earning->unit->value,
            'earned' => $earning->units,
            'bonus' => $earning->bonus,
            'reason' => $earning->reason,
            'membership_number' => $earning->account?->membership_number,
            'balance' => $earning->account?->fresh()?->balance($earning->unit),
        ], $result['visit']->replayed ? 200 : 201);
    }

    public function redeemPage(Tenant $tenant): View
    {
        abort_unless($this->rewards->redeemable($tenant), 403, __('Your plan does not include loyalty.'));
        $branchIds = $this->branchIds($tenant);

        return view('tenant.loyalty.redeem', [
            'tenant' => $tenant,
            'redemptions' => LoyaltyRewardRedemption::query()->with(['branch', 'redeemer', 'claim.reward'])
                ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds ?: [0]))
                ->latest('redeemed_at')->limit(20)->get(),
            'reversalDays' => (int) config('loyalty.redemption_reversal_days', 7),
        ]);
    }

    public function redeem(Request $request, Tenant $tenant): JsonResponse
    {
        try {
            $redemption = $this->rewards->redeem((string) $request->input('code'), $this->branch($request), [
                'receipt' => $request->input('receipt'),
                'amount' => $request->input('amount'),
                'idempotency_key' => $request->header('Idempotency-Key', (string) $request->input('idempotency_key')),
            ], $request->user());
        } catch (LoyaltyRejected $e) {
            return $this->rejected($e->reason, $e->getMessage(), $e->field);
        }
        $claim = $redemption->claim()->with('reward.item')->firstOrFail();

        return response()->json([
            'redemption' => $redemption->public_id,
            'replayed' => ! $redemption->wasRecentlyCreated,
            'reward' => ['name' => $claim->reward->name, 'gives' => $claim->reward->valueSummary()],
            'receipt' => $redemption->receipt_reference,
        ], $redemption->wasRecentlyCreated ? 201 : 200);
    }

    public function reverse(Request $request, Tenant $tenant, LoyaltyRewardRedemption $redemption): RedirectResponse
    {
        try {
            $this->rewards->reverseRedemption($redemption, $request->input('reason'), $request->user());
        } catch (LoyaltyRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', __('Redemption reversed. The reward is cancelled and the balance went back to the member.'));
    }

    /** By visit code (shown on the customer's phone) or membership number. */
    private function customer(Request $request): Customer
    {
        $code = trim((string) $request->input('visit_code'));
        $number = preg_replace('/\D/', '', (string) $request->input('membership_number')) ?? '';
        $customer = match (true) {
            $code !== '' => $this->customers->findByVisitCode($code),
            strlen($number) === 8 => Customer::query()->whereKey(LoyaltyAccount::query()->where('membership_number', $number)->value('customer_id'))->first(),
            default => null,
        };

        return $customer ?? throw new LoyaltyRejected('customer', __('No customer has this visit code or membership number.'), 'customer');
    }

    private function branch(Request $request): Branch
    {
        return Branch::query()->where('public_id', (string) $request->input('branch'))->first()
            ?? throw new LoyaltyRejected('branch', __('Choose the branch.'), 'branch');
    }

    private function rejected(string $reason, string $message, ?string $field): JsonResponse
    {
        $status = match ($reason) {
            'forbidden', 'plan' => 403,
            'not_found' => 404,
            'redeemed', 'idempotency', 'duplicate_receipt', 'void', 'expired' => 409,
            default => 422,
        };

        return response()->json(['reason' => $reason, 'message' => $message, 'field' => $field], $status);
    }

    /** @return list<int>|null */
    private function branchIds(Tenant $tenant): ?array
    {
        $membership = $this->access->membershipFor(auth()->user(), $tenant);

        return $membership === null ? [] : $this->access->branchIds($membership);
    }
}
