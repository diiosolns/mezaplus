<?php

namespace App\Livewire\Tenant\Loyalty;

use App\Enums\Loyalty\ProgramType;
use App\Enums\Tenancy\BranchStatus;
use App\Exceptions\Loyalty\LoyaltyRejected;
use App\Livewire\Concerns\TenantAware;
use App\Models\Loyalty\LoyaltyAccount;
use App\Models\Loyalty\LoyaltyProgram;
use App\Models\Tenancy\Branch;
use App\Services\Billing\FeatureAccessService;
use App\Services\Loyalty\LoyaltyProgramService;
use App\Support\Money;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * SRS §10.3 LoyaltyProgramBuilder (ADR-0020 §1, §5–8): name, points or stamps, the earning rule
 * (spend unit and rate, or stamps per visit), minimum spend, welcome and birthday bonuses, expiry
 * and branches. A live example shows what a purchase earns. Every value is checked again in
 * LoyaltyInput; the type is locked once a customer has joined.
 */
class LoyaltyProgramBuilder extends Component
{
    use TenantAware;

    #[Locked]
    public ?string $programPublicId = null;

    #[Locked]
    public bool $typeLocked = false;

    #[Locked]
    public string $status = 'draft';

    public string $name = '';

    public string $description = '';

    public string $program_type = 'points';

    public string $earning_rate = '1';

    public string $spend_unit = '1000';

    public string $min_spend = '';

    public string $welcome_bonus = '';

    public string $birthday_bonus = '';

    public string $expiry_days = '365';

    /** @var list<string> */
    public array $branches = [];

    public string $example = '25000';

    public function mount(?LoyaltyProgram $program = null): void
    {
        if ($program === null) {
            Gate::authorize('create', LoyaltyProgram::class);
            $this->branches = Branch::query()->where('status', BranchStatus::Active->value)->orderBy('name')->pluck('public_id')->all();
            $this->program_type = $this->allowed(ProgramType::Points) || ! $this->allowed(ProgramType::Visits) ? 'points' : 'visits';

            return;
        }

        Gate::authorize('update', $program);
        $program->load('branches');
        $this->programPublicId = $program->public_id;
        $this->status = $program->status->value;
        $this->typeLocked = LoyaltyAccount::query()->where('program_id', $program->id)->exists();
        $this->name = $program->name;
        $this->description = (string) $program->description;
        $this->program_type = $program->program_type->value;
        $this->earning_rate = (string) $program->earning_rate;
        $this->spend_unit = $program->spend_unit !== null ? rtrim(rtrim((string) $program->spend_unit, '0'), '.') : '1000';
        $this->min_spend = $program->min_spend !== null ? rtrim(rtrim((string) $program->min_spend, '0'), '.') : '';
        $this->welcome_bonus = $program->welcome_bonus > 0 ? (string) $program->welcome_bonus : '';
        $this->birthday_bonus = $program->birthday_bonus > 0 ? (string) $program->birthday_bonus : '';
        $this->expiry_days = (string) $program->expiry_days;
        $this->branches = $program->branches->pluck('public_id')->all();
    }

    public function save(LoyaltyProgramService $programs): mixed
    {
        $this->resetErrorBag();
        $data = [
            'name' => $this->name, 'description' => $this->description, 'program_type' => $this->program_type,
            'earning_rate' => $this->earning_rate, 'spend_unit' => $this->spend_unit, 'min_spend' => $this->min_spend,
            'welcome_bonus' => $this->welcome_bonus, 'birthday_bonus' => $this->birthday_bonus,
            'expiry_days' => $this->expiry_days, 'branches' => $this->branches,
        ];

        try {
            if ($this->programPublicId === null) {
                Gate::authorize('create', LoyaltyProgram::class);
                $programs->save(null, $data, auth()->user());
                session()->flash('status', __('Draft saved. Add rewards, then start the programme.'));
            } else {
                $program = LoyaltyProgram::query()->where('public_id', $this->programPublicId)->firstOrFail();
                Gate::authorize('update', $program);
                $programs->save($program, $data, auth()->user());
                session()->flash('status', __('Programme saved. Changes apply to new earnings only.'));
            }
        } catch (LoyaltyRejected $e) {
            $this->addError($e->field ?? 'name', $e->getMessage());

            return null;
        }

        return $this->redirectRoute('tenant.loyalty.index', ['tenant' => $this->tenant()], navigate: false);
    }

    public function render(): View
    {
        return view('livewire.tenant.loyalty.loyalty-program-builder', [
            'types' => ProgramType::cases(),
            'allowedTypes' => array_values(array_filter(ProgramType::cases(), fn (ProgramType $t): bool => $this->allowed($t))),
            'branchOptions' => Branch::query()->where('status', BranchStatus::Active->value)->orderBy('name')->get(['public_id', 'name']),
            'preview' => $this->preview(),
        ]);
    }

    /** What the example purchase earns with the current settings (display only). */
    private function preview(): ?string
    {
        $type = ProgramType::tryFrom($this->program_type);
        $rate = ctype_digit($this->earning_rate) ? (int) $this->earning_rate : 0;
        if ($type === null || $rate < 1) {
            return null;
        }
        if ($type === ProgramType::Visits) {
            return __('Every verified visit earns :units.', ['units' => $type->unit()->format($rate)]);
        }
        $amount = self::amount($this->example);
        $unit = self::amount($this->spend_unit);
        if ($amount === null || $unit === null || Money::compare($unit, '1.00') < 0) {
            return null;
        }
        $min = self::amount($this->min_spend);
        if ($min !== null && Money::compare($amount, $min) < 0) {
            return __('A purchase of :amount is below the minimum spend and earns nothing.', ['amount' => Money::format($amount)]);
        }
        $units = intdiv(Money::toCents($amount), Money::toCents($unit)) * $rate;

        return __('A purchase of :amount earns :units.', ['amount' => Money::format($amount), 'units' => $type->unit()->format($units)]);
    }

    private static function amount(string $value): ?string
    {
        $value = str_replace([',', ' '], '', trim($value));

        return preg_match('/^\d{1,13}(\.\d{1,2})?$/', $value) === 1 ? $value : null;
    }

    private function allowed(ProgramType $type): bool
    {
        return app(FeatureAccessService::class)->enabled($this->tenant(), $type->feature());
    }
}
