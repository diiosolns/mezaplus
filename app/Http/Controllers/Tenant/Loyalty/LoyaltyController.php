<?php

namespace App\Http\Controllers\Tenant\Loyalty;

use App\Enums\Loyalty\ProgramStatus;
use App\Enums\Loyalty\RewardStatus;
use App\Exceptions\Loyalty\LoyaltyRejected;
use App\Exceptions\Restaurant\UnsafeUpload;
use App\Http\Controllers\Controller;
use App\Models\Loyalty\LoyaltyAccount;
use App\Models\Loyalty\LoyaltyProgram;
use App\Models\Loyalty\LoyaltyReward;
use App\Models\Loyalty\LoyaltyRewardClaim;
use App\Models\Loyalty\LoyaltyTransaction;
use App\Models\Menu\MenuItem;
use App\Models\Tenancy\Tenant;
use App\Services\Access\TenantAccessService;
use App\Services\Loyalty\LoyaltyEarningService;
use App\Services\Loyalty\LoyaltyLedgerService;
use App\Services\Loyalty\LoyaltyProgramService;
use App\Services\Loyalty\LoyaltyRewardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Workspace loyalty (SRS §09.2 loyalty.*, ADR-0020): the overview of the programme, its rewards
 * and recent activity; the programme builder pages (Livewire LoyaltyProgramBuilder) and lifecycle
 * actions; reward forms; a member's account with its ledger, manual adjustments and voucher
 * cancellation. Configuration needs loyalty.configure with all-branch scope (LoyaltyProgramPolicy);
 * adjustments and cancellations need loyalty.adjust (checked again in the services).
 */
class LoyaltyController extends Controller
{
    public function __construct(
        private readonly LoyaltyProgramService $programs,
        private readonly LoyaltyEarningService $earning,
        private readonly LoyaltyRewardService $rewards,
        private readonly LoyaltyLedgerService $ledger,
    ) {}

    public function index(Request $request, Tenant $tenant): View
    {
        Gate::authorize('viewAny', LoyaltyProgram::class);
        $program = $this->programs->live()
            ?? LoyaltyProgram::query()->where('status', ProgramStatus::Draft->value)->latest('id')->first();

        return view('tenant.loyalty.index', [
            'tenant' => $tenant,
            'program' => $program?->load(['branches', 'rewards.item', 'rewards' => fn ($q) => $q->where('status', '<>', RewardStatus::Archived->value)->orderBy('sort_order')->orderBy('required_units')]),
            'archived' => LoyaltyProgram::query()->where('status', ProgramStatus::Archived->value)->latest('archived_at')->limit(5)->get(),
            'canConfigure' => Gate::allows('create', LoyaltyProgram::class),
            'members' => $program ? LoyaltyAccount::query()->where('program_id', $program->id)->where('status', 'active')->count() : 0,
            'outstanding' => $program ? (int) LoyaltyAccount::query()->where('program_id', $program->id)->sum($program->unit()->balanceColumn()) : 0,
            'issued' => $program ? LoyaltyRewardClaim::query()->whereIn('reward_id', $program->rewards->pluck('id'))->where('status', 'issued')->count() : 0,
            'accounts' => $program ? LoyaltyAccount::query()->with('customer')->where('program_id', $program->id)
                ->when(trim((string) $request->query('number')) !== '', fn ($q) => $q->where('membership_number', preg_replace('/\D/', '', (string) $request->query('number'))))
                ->latest('last_activity_at')->paginate(15)->withQueryString() : null,
        ]);
    }

    public function create(Tenant $tenant): View|RedirectResponse
    {
        Gate::authorize('create', LoyaltyProgram::class);
        if (! $this->programs->planAllows($tenant)) {
            return redirect()->route('tenant.loyalty.index', $tenant)->with('error', __('Your plan does not include loyalty.'));
        }

        return view('tenant.loyalty.program', ['tenant' => $tenant, 'program' => null]);
    }

    public function edit(Tenant $tenant, LoyaltyProgram $program): View|RedirectResponse
    {
        Gate::authorize('update', $program);
        if ($program->status === ProgramStatus::Archived) {
            return redirect()->route('tenant.loyalty.index', $tenant)->with('error', __('An archived programme cannot be changed.'));
        }

        return view('tenant.loyalty.program', ['tenant' => $tenant, 'program' => $program]);
    }

    public function activate(Request $request, Tenant $tenant, LoyaltyProgram $program): RedirectResponse
    {
        Gate::authorize('update', $program);

        return $this->act(fn () => $this->programs->activate($program, $request->user()), __('Programme started. Customers earn at every visit you record.'));
    }

    public function pause(Request $request, Tenant $tenant, LoyaltyProgram $program): RedirectResponse
    {
        Gate::authorize('update', $program);

        return $this->act(fn () => $this->programs->pause($program, $request->user()), __('Programme paused. Nobody earns until you resume it; members can still claim rewards.'));
    }

    public function resume(Request $request, Tenant $tenant, LoyaltyProgram $program): RedirectResponse
    {
        Gate::authorize('update', $program);

        return $this->act(fn () => $this->programs->resume($program, $request->user()), __('Programme resumed.'));
    }

    public function archive(Request $request, Tenant $tenant, LoyaltyProgram $program): RedirectResponse
    {
        Gate::authorize('update', $program);

        return $this->act(fn () => $this->programs->archive($program, $request->user()), __('Programme archived. Reward vouchers already issued can still be used until they expire.'));
    }

    public function createReward(Tenant $tenant, LoyaltyProgram $program): View|RedirectResponse
    {
        Gate::authorize('update', $program);

        return $this->rewardForm($tenant, $program, null);
    }

    public function editReward(Tenant $tenant, LoyaltyReward $reward): View|RedirectResponse
    {
        $program = LoyaltyProgram::query()->findOrFail($reward->program_id);
        Gate::authorize('update', $program);

        return $this->rewardForm($tenant, $program, $reward);
    }

    public function storeReward(Request $request, Tenant $tenant, LoyaltyProgram $program): RedirectResponse
    {
        Gate::authorize('update', $program);

        return $this->saveReward($request, $tenant, $program, null);
    }

    public function updateReward(Request $request, Tenant $tenant, LoyaltyReward $reward): RedirectResponse
    {
        $program = LoyaltyProgram::query()->findOrFail($reward->program_id);
        Gate::authorize('update', $program);

        return $this->saveReward($request, $tenant, $program, $reward);
    }

    public function rewardStatus(Request $request, Tenant $tenant, LoyaltyReward $reward): RedirectResponse
    {
        Gate::authorize('update', LoyaltyProgram::query()->findOrFail($reward->program_id));
        $status = RewardStatus::tryFrom((string) $request->input('status'));
        if ($status === null) {
            return back()->with('error', __('Choose a status.'));
        }

        return $this->act(fn () => $this->programs->setRewardStatus($reward, $status, $request->user()), __('Reward updated.'));
    }

    public function storeRewardImage(Request $request, Tenant $tenant, LoyaltyReward $reward): RedirectResponse
    {
        Gate::authorize('update', LoyaltyProgram::query()->findOrFail($reward->program_id));
        $request->validate(['image' => ['required', 'file', 'max:'.(int) config('media.max_upload_kb', 5120)]]);

        try {
            $this->programs->setRewardImage($reward, $request->file('image'), $request->user());
        } catch (UnsafeUpload|LoyaltyRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', __('Image saved.'));
    }

    public function destroyRewardImage(Request $request, Tenant $tenant, LoyaltyReward $reward): RedirectResponse
    {
        Gate::authorize('update', LoyaltyProgram::query()->findOrFail($reward->program_id));

        return $this->act(fn () => $this->programs->removeRewardImage($reward, $request->user()), __('Image removed.'));
    }

    public function account(Tenant $tenant, LoyaltyAccount $account): View
    {
        Gate::authorize('viewAny', LoyaltyProgram::class);
        $account->load(['customer', 'program']);
        $unit = $account->program->unit();

        return view('tenant.loyalty.account', [
            'tenant' => $tenant,
            'account' => $account,
            'unit' => $unit,
            'available' => $this->ledger->available($account, $unit),
            'transactions' => LoyaltyTransaction::query()->with(['branch', 'creator'])->where('account_id', $account->id)
                ->latest('occurred_at')->latest('id')->paginate(20)->withQueryString(),
            'claims' => LoyaltyRewardClaim::query()->with(['reward', 'redemption.branch'])->where('account_id', $account->id)->latest('claimed_at')->limit(20)->get(),
            'canAdjust' => app(TenantAccessService::class)->can(auth()->user(), 'loyalty.adjust'),
            'maxAdjustment' => (int) config('loyalty.max_adjustment', 100000),
            'reversalDays' => (int) config('loyalty.redemption_reversal_days', 7),
        ]);
    }

    public function adjust(Request $request, Tenant $tenant, LoyaltyAccount $account): RedirectResponse
    {
        $units = ltrim(trim((string) $request->input('units')), '+-');
        $signed = $request->input('direction') === 'debit' ? '-'.$units : $units;

        try {
            $this->earning->adjust($account, $signed, $request->input('reason'), (string) $request->input('idempotency_key'), $request->user());
        } catch (LoyaltyRejected $e) {
            return back()->withErrors([$e->field ?? 'units' => $e->getMessage()])->withInput();
        }

        return back()->with('status', __('Balance adjusted.'));
    }

    public function voidClaim(Request $request, Tenant $tenant, LoyaltyRewardClaim $claim): RedirectResponse
    {
        return $this->act(fn () => $this->rewards->void($claim, $request->input('reason'), $request->user()), __('Reward cancelled. The balance went back to the member.'));
    }

    private function rewardForm(Tenant $tenant, LoyaltyProgram $program, ?LoyaltyReward $reward): View|RedirectResponse
    {
        if ($program->status === ProgramStatus::Archived || $reward?->status === RewardStatus::Archived) {
            return redirect()->route('tenant.loyalty.index', $tenant)->with('error', __('An archived programme cannot be changed.'));
        }

        return view('tenant.loyalty.reward', [
            'tenant' => $tenant,
            'program' => $program,
            'reward' => $reward?->load(['item', 'image']),
            'items' => MenuItem::query()->orderBy('name')->get(['id', 'public_id', 'name']),
        ]);
    }

    private function saveReward(Request $request, Tenant $tenant, LoyaltyProgram $program, ?LoyaltyReward $reward): RedirectResponse
    {
        try {
            $this->programs->saveReward($program, $reward, $request->only([
                'name', 'description', 'required_units', 'reward_type', 'reward_value', 'max_discount_amount',
                'reward_item', 'stock_limit', 'per_customer_limit', 'validity_days', 'sort_order',
            ]), $request->user());
        } catch (LoyaltyRejected $e) {
            return back()->withErrors([$e->field ?? 'name' => $e->getMessage()])->withInput();
        }

        return redirect()->route('tenant.loyalty.index', $tenant)->with('status', __('Reward saved.'));
    }

    private function act(callable $action, string $message): RedirectResponse
    {
        try {
            $action();
        } catch (LoyaltyRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $message);
    }
}
