<?php

namespace App\Livewire\Tenant\Loyalty;

use App\Exceptions\Customer\CustomerRejected;
use App\Exceptions\Loyalty\LoyaltyRejected;
use App\Livewire\Concerns\TenantAware;
use App\Models\Customer\Customer;
use App\Models\Loyalty\LoyaltyAccount;
use App\Models\Tenancy\Branch;
use App\Services\Access\TenantAccessService;
use App\Services\Customer\CustomerService;
use App\Services\Loyalty\LoyaltyEarningService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * SRS §10.3 PointsAwardForm (ADR-0020 §4–6): find the member by the visit code on their phone
 * or their 8-digit membership number, then record the receipt and amount at a programme branch.
 * The verified visit and the points or stamps it earns are saved in one transaction; a receipt
 * counts once per branch and a fresh idempotency key per customer stops double clicks.
 */
class PointsAwardForm extends Component
{
    use TenantAware;

    public string $branch = '';

    public string $lookup = '';

    public string $receipt = '';

    public string $amount = '';

    #[Locked]
    public ?string $customerPublicId = null;

    /** @var array<string, mixed>|null */
    #[Locked]
    public ?array $found = null;

    /** @var array<string, mixed>|null */
    #[Locked]
    public ?array $result = null;

    #[Locked]
    public string $idempotencyKey = '';

    public function mount(): void
    {
        $this->branch = (string) $this->branches()->first()?->public_id;
    }

    public function find(CustomerService $customers, LoyaltyEarningService $earning): void
    {
        $this->resetErrorBag();
        $this->found = null;
        $this->result = null;
        $this->customerPublicId = null;
        if (! $this->throttle()) {
            return;
        }

        $digits = preg_replace('/\D/', '', $this->lookup) ?? '';
        $customer = $customers->findByVisitCode($this->lookup);
        if ($customer === null && strlen($digits) === 8 && strlen(trim($this->lookup)) <= 10) {
            $customerId = LoyaltyAccount::query()->where('membership_number', $digits)->value('customer_id');
            $customer = $customerId ? Customer::query()->where('status', 'active')->find($customerId) : null;
        }
        if ($customer === null) {
            $this->addError('lookup', __('No customer has this visit code or membership number. Visit codes change every few minutes: ask for the current one.'));

            return;
        }

        $program = $earning->earningProgram($this->tenant());
        $account = $program ? LoyaltyAccount::query()->where('customer_id', $customer->id)->where('program_id', $program->id)->first() : null;
        $this->customerPublicId = $customer->public_id;
        $this->found = [
            'name' => $customer->displayName(),
            'number' => $account?->displayNumber(),
            'balance' => $account !== null ? $program->unit()->format($account->balance($program->unit())) : null,
        ];
        $this->idempotencyKey = (string) Str::uuid();
        $this->receipt = '';
        $this->amount = '';
    }

    public function award(LoyaltyEarningService $earning): void
    {
        $this->resetErrorBag();
        $branch = $this->selectedBranch();
        $customer = $this->customerPublicId !== null ? Customer::query()->where('public_id', $this->customerPublicId)->first() : null;
        if ($branch === null) {
            $this->addError('branch', __('Choose the branch.'));

            return;
        }
        if ($customer === null) {
            $this->addError('lookup', __('Find the customer first.'));

            return;
        }

        try {
            $out = $earning->award($customer, $branch, [
                'receipt' => $this->receipt,
                'amount' => $this->amount,
                'idempotency_key' => $this->idempotencyKey,
            ], auth()->user());
        } catch (LoyaltyRejected|CustomerRejected $e) {
            $this->addError($e->field ?? 'award', $e->getMessage());

            return;
        }

        $result = $out['earning'];
        $account = $result->account?->fresh();
        $this->result = [
            'name' => $customer->displayName(),
            'receipt' => $out['visit']->visit->receipt_reference,
            'amount' => Money::format((string) $out['visit']->visit->purchase_amount),
            'replayed' => $out['visit']->replayed,
            'earned' => $result->units > 0 ? $result->unit->format($result->units) : null,
            'bonus' => $result->bonus > 0 ? $result->unit->format($result->bonus) : null,
            'why' => $result->total() === 0 ? $this->why($result->reason) : null,
            'balance' => $account ? $result->unit->format($account->balance($result->unit)) : null,
            'number' => $account?->displayNumber(),
        ];
        $this->found = null;
        $this->customerPublicId = null;
        $this->lookup = '';
    }

    public function startOver(): void
    {
        $this->resetErrorBag();
        $this->found = null;
        $this->result = null;
        $this->customerPublicId = null;
        $this->lookup = '';
        $this->receipt = '';
        $this->amount = '';
    }

    public function render(): View
    {
        return view('livewire.tenant.loyalty.points-award-form', ['branches' => $this->branches()]);
    }

    private function why(?string $reason): string
    {
        return match ($reason) {
            'min_spend' => __('The purchase is below the minimum spend.'),
            'too_small' => __('The purchase is too small to earn.'),
            'daily_limit' => __('This customer already earned a stamp at this branch today.'),
            'paused' => __('The programme is paused.'),
            'branch' => __('This branch is not part of the loyalty programme.'),
            'closed' => __('This loyalty account is closed.'),
            default => __('Nothing was earned for this visit.'),
        };
    }

    private function throttle(): bool
    {
        $key = 'loyalty-lookup:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, 30)) {
            $this->addError('lookup', __('Too many attempts. Wait a minute and try again.'));

            return false;
        }
        RateLimiter::hit($key, 60);

        return true;
    }

    /**
     * Programme branches where the member may award.
     *
     * @return Collection<int, Branch>
     */
    private function branches(): Collection
    {
        $access = app(TenantAccessService::class);
        $program = app(LoyaltyEarningService::class)->earningProgram($this->tenant());
        if ($program === null) {
            return new Collection;
        }

        return $program->branches()->where('branches.status', 'active')->orderBy('name')->get()
            ->filter(fn (Branch $b): bool => $access->can(auth()->user(), 'loyalty.award', branch: $b))->values();
    }

    private function selectedBranch(): ?Branch
    {
        return $this->branch === '' ? null : $this->branches()->firstWhere('public_id', $this->branch);
    }
}
