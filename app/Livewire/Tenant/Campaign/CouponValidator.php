<?php

namespace App\Livewire\Tenant\Campaign;

use App\DTOs\Campaign\CouponCheck;
use App\Exceptions\Campaign\CouponRejected;
use App\Livewire\Concerns\TenantAware;
use App\Models\Tenancy\Branch;
use App\Services\Access\TenantAccessService;
use App\Services\Campaign\CouponRedemptionService;
use App\Support\Campaign\OfferText;
use App\Support\Money;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * SRS §10.3 CouponValidator (ADR-0018 §9): step 1 checks a voucher (read-only; waiters and
 * cashiers), step 2 redeems it with the receipt, the purchase amount and the qualifying items
 * (cashiers, managers, owners). The server computes the discount. Each check gets a fresh
 * idempotency key, so a double click or a retried request never redeems twice. Checks are rate
 * limited per staff member, like the HTTP endpoints.
 */
class CouponValidator extends Component
{
    use TenantAware;

    public string $branch = '';

    public string $code = '';

    public string $receipt = '';

    public string $amount = '';

    /** @var array<string, int|string> public id => quantity */
    public array $quantities = [];

    /** @var array<string, mixed>|null */
    #[Locked]
    public ?array $check = null;

    /** @var array<string, mixed>|null */
    #[Locked]
    public ?array $result = null;

    #[Locked]
    public string $idempotencyKey = '';

    /** The code that was checked: redeeming always uses it, whatever the field holds now. */
    #[Locked]
    public string $checkedCode = '';

    public function mount(): void
    {
        $this->branch = (string) $this->branches()->first()?->public_id;
    }

    public function updatedBranch(): void
    {
        $this->startOver(keepCode: true);
    }

    public function validateCode(CouponRedemptionService $coupons): void
    {
        $this->resetErrorBag();
        $this->check = null;
        $this->result = null;
        if (! $this->throttle()) {
            return;
        }
        $branch = $this->selectedBranch();
        if ($branch === null) {
            $this->addError('branch', __('Choose the branch.'));

            return;
        }

        try {
            $check = $coupons->validate($this->code, $branch, auth()->user());
        } catch (CouponRejected $e) {
            $this->addError($e->field ?? 'code', $e->getMessage());

            return;
        }

        $this->check = $this->present($check);
        $this->checkedCode = $this->code;
        $this->idempotencyKey = (string) Str::uuid();
        $this->quantities = [];
        $this->receipt = '';
        $this->amount = '';
    }

    public function redeem(CouponRedemptionService $coupons): void
    {
        $this->resetErrorBag();
        if ($this->check === null || ! $this->check['usable'] || ! $this->canRedeem()) {
            return;
        }
        if (! $this->throttle()) {
            return;
        }
        $branch = $this->selectedBranch();
        if ($branch === null) {
            $this->addError('branch', __('Choose the branch.'));

            return;
        }

        try {
            $result = $coupons->redeem($this->checkedCode, $branch, [
                'receipt' => $this->receipt,
                'amount' => $this->amount,
                'items' => $this->quantities,
                'idempotency_key' => $this->idempotencyKey,
            ], auth()->user());
        } catch (CouponRejected $e) {
            $this->addError($e->field ?? 'redeem', $e->getMessage());

            return;
        }

        $r = $result->redemption;
        $this->result = [
            'discount' => Money::format((string) $r->discount_amount),
            'purchase' => Money::format((string) $r->purchase_amount),
            'to_pay' => Money::format(Money::subtract((string) $r->purchase_amount, (string) $r->discount_amount)),
            'receipt' => $r->receipt_reference,
            'replayed' => $result->replayed,
        ];
        $this->check = null;
        $this->code = '';
        $this->checkedCode = '';
    }

    public function startOver(bool $keepCode = false): void
    {
        $this->resetErrorBag();
        $this->check = null;
        $this->result = null;
        $this->quantities = [];
        $this->receipt = '';
        $this->amount = '';
        $this->checkedCode = '';
        if (! $keepCode) {
            $this->code = '';
        }
    }

    public function render(): View
    {
        return view('livewire.tenant.campaign.coupon-validator', [
            'branches' => $this->branches(),
            'canRedeem' => $this->canRedeem(),
        ]);
    }

    /** @return array<string, mixed> */
    private function present(CouponCheck $check): array
    {
        $tz = app(TenantContext::class)->tenantOrFail('coupon validator')->timezone;
        $campaign = $check->campaign;

        return [
            'usable' => $check->usable,
            'message' => $check->message,
            'status' => $check->status->label(),
            'badge' => $check->status->badgeClass(),
            'masked' => $check->coupon->maskedCode(),
            'title' => $campaign->title,
            'reward' => OfferText::reward($campaign),
            'conditions' => OfferText::conditions($campaign->loadMissing(['menuItems', 'categories'])),
            'schedule' => OfferText::schedule($campaign),
            'expires' => $check->coupon->expires_at->setTimezone($tz)->format('j M Y H:i'),
            'items' => array_map(fn (array $i): array => $i + ['price' => Money::format($i['unit_price'])], $check->eligibleItems),
            'items_required' => $check->itemsRequired,
            'min_spend' => $check->minSpend !== null ? Money::format($check->minSpend) : null,
            'min_quantity' => $check->minQuantity,
        ];
    }

    private function canRedeem(): bool
    {
        $branch = $this->selectedBranch();

        return $branch !== null && app(TenantAccessService::class)->can(auth()->user(), 'coupons.redeem', branch: $branch);
    }

    private function throttle(): bool
    {
        $key = 'coupon-check:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, (int) config('campaigns.checks_per_minute', 30))) {
            $this->addError('code', __('Too many attempts. Wait a minute and try again.'));

            return false;
        }
        RateLimiter::hit($key, 60);

        return true;
    }

    /**
     * Branches where the member may check vouchers.
     *
     * @return Collection<int, Branch>
     */
    private function branches(): Collection
    {
        $access = app(TenantAccessService::class);

        return Branch::query()->where('status', 'active')->orderBy('name')->get()
            ->filter(fn (Branch $b): bool => $access->can(auth()->user(), 'coupons.validate', branch: $b))->values();
    }

    private function selectedBranch(): ?Branch
    {
        return $this->branch === '' ? null : $this->branches()->firstWhere('public_id', $this->branch);
    }
}
