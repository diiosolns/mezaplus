<?php

namespace App\Livewire\Tenant\Loyalty;

use App\Exceptions\Loyalty\LoyaltyRejected;
use App\Livewire\Concerns\TenantAware;
use App\Models\Tenancy\Branch;
use App\Services\Access\TenantAccessService;
use App\Services\Loyalty\LoyaltyRewardService;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Redeem a loyalty reward voucher (ADR-0020 §10). Step 1 checks the 10-character code (no state
 * change); step 2 records the receipt and, optionally, the purchase amount, and marks the voucher
 * used. Each check gets a fresh idempotency key, so a double click never redeems twice; the
 * voucher itself can be used once. Checks are rate limited per staff member.
 */
class RewardRedeemer extends Component
{
    use TenantAware;

    public string $branch = '';

    public string $code = '';

    public string $receipt = '';

    public string $amount = '';

    /** @var array<string, mixed>|null */
    #[Locked]
    public ?array $check = null;

    /** @var array<string, mixed>|null */
    #[Locked]
    public ?array $result = null;

    #[Locked]
    public string $idempotencyKey = '';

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

    public function checkCode(LoyaltyRewardService $rewards): void
    {
        $this->resetErrorBag();
        $this->check = null;
        $this->result = null;
        if (! $this->throttle()) {
            return;
        }
        $claim = $rewards->find($this->code);
        if ($claim === null) {
            $this->addError('code', __('This reward code is not valid.'));

            return;
        }

        $tz = app(TenantContext::class)->tenantOrFail('reward redeemer')->timezone;
        $usable = $claim->isUsable();
        $this->check = [
            'usable' => $usable,
            'status' => $usable ? $claim->status->label() : ($claim->status->value === 'issued' ? __('Expired') : $claim->status->label()),
            'badge' => $usable ? 'bg-success-lt' : 'bg-secondary-lt',
            'reward' => $claim->reward->name,
            'gives' => $claim->reward->valueSummary(),
            'member' => $claim->account->customer->displayName(),
            'number' => $claim->account->displayNumber(),
            'suffix' => $claim->code_suffix,
            'expires' => $claim->expires_at->setTimezone($tz)->format('j M Y H:i'),
            'used' => $claim->redemption?->redeemed_at?->setTimezone($tz)->format('j M Y H:i'),
        ];
        $this->checkedCode = $this->code;
        $this->idempotencyKey = (string) Str::uuid();
        $this->receipt = '';
        $this->amount = '';
    }

    public function redeem(LoyaltyRewardService $rewards): void
    {
        $this->resetErrorBag();
        if ($this->check === null || ! $this->check['usable']) {
            return;
        }
        $branch = $this->selectedBranch();
        if ($branch === null) {
            $this->addError('branch', __('Choose the branch.'));

            return;
        }

        try {
            $redemption = $rewards->redeem($this->checkedCode, $branch, [
                'receipt' => $this->receipt,
                'amount' => $this->amount,
                'idempotency_key' => $this->idempotencyKey,
            ], auth()->user());
        } catch (LoyaltyRejected $e) {
            $this->addError($e->field === 'code' || $e->field === null ? 'redeem' : $e->field, $e->getMessage());

            return;
        }

        $this->result = [
            'reward' => $this->check['reward'],
            'gives' => $this->check['gives'],
            'receipt' => $redemption->receipt_reference,
            'replayed' => ! $redemption->wasRecentlyCreated,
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
        $this->receipt = '';
        $this->amount = '';
        $this->checkedCode = '';
        if (! $keepCode) {
            $this->code = '';
        }
    }

    public function render(): View
    {
        return view('livewire.tenant.loyalty.reward-redeemer', ['branches' => $this->branches()]);
    }

    private function throttle(): bool
    {
        $key = 'loyalty-check:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, 30)) {
            $this->addError('code', __('Too many attempts. Wait a minute and try again.'));

            return false;
        }
        RateLimiter::hit($key, 60);

        return true;
    }

    /**
     * Branches where the member may redeem rewards.
     *
     * @return Collection<int, Branch>
     */
    private function branches(): Collection
    {
        $access = app(TenantAccessService::class);

        return Branch::query()->where('status', 'active')->orderBy('name')->get()
            ->filter(fn (Branch $b): bool => $access->can(auth()->user(), 'loyalty.redeem', branch: $b))->values();
    }

    private function selectedBranch(): ?Branch
    {
        return $this->branch === '' ? null : $this->branches()->firstWhere('public_id', $this->branch);
    }
}
