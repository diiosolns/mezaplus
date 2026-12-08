<?php

namespace App\Http\Controllers\Tenant\Campaign;

use App\Enums\Campaign\CouponStatus;
use App\Exceptions\Campaign\CouponRejected;
use App\Http\Controllers\Controller;
use App\Models\Campaign\Coupon;
use App\Models\Campaign\CouponRedemption;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Access\TenantAccessService;
use App\Services\Campaign\CouponRedemptionService;
use App\Support\Campaign\OfferText;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Workspace vouchers (SRS §09.2 coupons.*, ADR-0018 §9–11, §13–14): the check-and-redeem page
 * (Livewire CouponValidator), voucher and redemption lists showing only the last four
 * characters of codes, and reversal. POST /coupons/validate and /coupons/redeem answer JSON for
 * till integrations. These routes stay usable while the subscription is restricted, so vouchers
 * already issued are honoured. Branch scope: lists show the member's branches only.
 */
class CouponController extends Controller
{
    public function __construct(
        private readonly CouponRedemptionService $coupons,
        private readonly TenantAccessService $access,
    ) {}

    public function index(Request $request, Tenant $tenant): View
    {
        abort_unless($this->coupons->available($tenant), 403, __('Vouchers are not available on your plan.'));
        $branchIds = $this->branchIds($request, $tenant);
        $status = CouponStatus::tryFrom((string) $request->query('status', ''));

        $redemptions = CouponRedemption::query()->with(['branch', 'campaign', 'redeemer', 'coupon', 'reversal'])
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds ?: [0]))
            ->latest('redeemed_at')->limit(20)->get();

        $vouchers = Coupon::query()->with('campaign')
            ->when($branchIds !== null, fn ($q) => $q->whereIn('campaign_id', DB::table('campaign_branches')->whereIn('branch_id', $branchIds ?: [0])->select('campaign_id')))
            ->when($status !== null, fn ($q) => $q->where('status', $status->value))
            ->latest('claimed_at')->paginate(20)->withQueryString();

        return view('tenant.coupons.index', [
            'tenant' => $tenant,
            'redemptions' => $redemptions,
            'vouchers' => $vouchers,
            'status' => $status,
            'reversalDays' => (int) config('campaigns.reversal_days', 7),
        ]);
    }

    public function validateCode(Request $request, Tenant $tenant): JsonResponse
    {
        try {
            $check = $this->coupons->validate((string) $request->input('code'), $this->branch($request), $request->user());
        } catch (CouponRejected $e) {
            return $this->rejected($e);
        }

        return response()->json([
            'usable' => $check->usable,
            'reason' => $check->reason,
            'message' => $check->message,
            'status' => $check->status->value,
            'voucher' => ['public_id' => $check->coupon->public_id, 'suffix' => $check->coupon->code_suffix, 'expires_at' => $check->coupon->expires_at->toIso8601String()],
            'campaign' => ['public_id' => $check->campaign->public_id, 'title' => $check->campaign->title, 'reward' => OfferText::reward($check->campaign), 'stackable' => $check->campaign->is_stackable],
            'eligible_items' => $check->eligibleItems,
            'min_spend' => $check->minSpend,
            'min_quantity' => $check->minQuantity,
        ]);
    }

    public function redeem(Request $request, Tenant $tenant): JsonResponse
    {
        try {
            $result = $this->coupons->redeem((string) $request->input('code'), $this->branch($request), [
                'receipt' => $request->input('receipt'),
                'amount' => $request->input('amount'),
                'items' => is_array($request->input('items')) ? $request->input('items') : [],
                'idempotency_key' => $request->header('Idempotency-Key', (string) $request->input('idempotency_key')),
            ], $request->user());
        } catch (CouponRejected $e) {
            return $this->rejected($e);
        }

        $r = $result->redemption;

        return response()->json([
            'redemption' => $r->public_id,
            'replayed' => $result->replayed,
            'purchase_amount' => (string) $r->purchase_amount,
            'eligible_amount' => (string) $r->eligible_amount,
            'discount_amount' => (string) $r->discount_amount,
            'amount_due' => Money::subtract((string) $r->purchase_amount, (string) $r->discount_amount),
            'receipt' => $r->receipt_reference,
        ], $result->replayed ? 200 : 201);
    }

    public function reverse(Request $request, Tenant $tenant, CouponRedemption $redemption): RedirectResponse
    {
        try {
            $this->coupons->reverse($redemption, (string) $request->input('reason'), $request->user());
        } catch (CouponRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', __('Redemption reversed. The voucher is cancelled and cannot be used again.'));
    }

    private function branch(Request $request): Branch
    {
        $branch = Branch::query()->where('public_id', (string) $request->input('branch'))->first();

        return $branch ?? throw new CouponRejected('branch', __('Choose the branch.'), 'branch');
    }

    private function rejected(CouponRejected $e): JsonResponse
    {
        $status = match ($e->reason) {
            'forbidden', 'feature' => 403,
            'not_found' => 404,
            'redeemed', 'idempotency', 'stacking', 'quota' => 409,
            default => 422,
        };

        return response()->json(['reason' => $e->reason, 'message' => $e->getMessage(), 'field' => $e->field], $status);
    }

    /** @return list<int>|null */
    private function branchIds(Request $request, Tenant $tenant): ?array
    {
        $membership = $this->access->membershipFor($request->user(), $tenant);

        return $membership === null ? [] : $this->access->branchIds($membership);
    }
}
