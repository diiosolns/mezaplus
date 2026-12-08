<?php

namespace App\Http\Controllers\Customer;

use App\Enums\Loyalty\ClaimStatus;
use App\Enums\Loyalty\RewardStatus;
use App\Exceptions\Loyalty\LoyaltyRejected;
use App\Http\Controllers\Customer\Concerns\PortalForms;
use App\Http\Middleware\ResolveCustomerSession;
use App\Models\Customer\Customer;
use App\Models\Loyalty\LoyaltyAccount;
use App\Models\Loyalty\LoyaltyReward;
use App\Models\Loyalty\LoyaltyRewardClaim;
use App\Models\Loyalty\LoyaltyTransaction;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Loyalty\LoyaltyEarningService;
use App\Services\Loyalty\LoyaltyLedgerService;
use App\Services\Loyalty\LoyaltyRewardService;
use App\Services\Qr\PublicPortal;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Loyalty on the portal (SRS §09.3, ADR-0020 §3, §10, §15, §17):
 *
 * - GET  /r/{restaurant}/loyalty and /loyalty/rewards: the programme, how to earn and the
 *   rewards; when signed in, the balance, membership number and claim buttons. The loyalty QR
 *   code opens this page.
 * - GET  /loyalty/account: the member's history and reward vouchers (signed in).
 * - POST /loyalty/join and /loyalty/rewards/{reward}/claim (signed in; form token, same-site
 *   Origin, rate limited; a claim carries an idempotency key, so a double tap claims once).
 * - GET  /loyalty/claims/{claim}: the member's reward voucher with its code.
 *
 * Only verified customers take part. The programme page needs the public menu to be visible;
 * the member's own history and vouchers stay reachable while the subscription is restricted
 * (vouchers already issued are honoured). Pages are private and never cached.
 */
class LoyaltyController extends PortalController
{
    use PortalForms;

    public function show(Request $request, string $restaurant): Response
    {
        return $this->private($this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($request): Response {
            return $this->landing($request, $tenant, $branch, $locale);
        }));
    }

    public function account(Request $request, string $restaurant): Response
    {
        return $this->private($this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($request): Response {
            $customer = ResolveCustomerSession::customer($request);
            if ($customer === null) {
                return $this->toSignIn($tenant, $branch);
            }
            $account = LoyaltyAccount::query()->with('program')->where('customer_id', $customer->id)->latest('id')->first();
            if ($account === null) {
                return $this->toLanding($tenant, $branch);
            }
            $unit = $account->program->unit();

            return $this->view('customer.loyalty-account', $tenant, $branch, $locale, [
                'account' => $account,
                'unit' => $unit,
                'available' => app(LoyaltyLedgerService::class)->available($account, $unit),
                'history' => LoyaltyTransaction::query()->with('branch')->where('account_id', $account->id)->latest('occurred_at')->latest('id')->limit(50)->get(),
                'claims' => LoyaltyRewardClaim::query()->with('reward')->where('account_id', $account->id)->latest('claimed_at')->limit(20)->get(),
                'signedIn' => $customer,
            ]);
        }, whileHidden: true));
    }

    public function join(Request $request, string $restaurant): Response
    {
        return $this->signedIn($request, $restaurant, 'loyalty-join', function (Tenant $tenant, ?Branch $branch, string $locale, Customer $customer) use ($request): Response {
            try {
                app(LoyaltyEarningService::class)->join($customer);
            } catch (LoyaltyRejected $e) {
                return $this->landing($request, $tenant, $branch, $locale, $e->getMessage(), 409);
            }

            return $this->toLanding($tenant, $branch, 'joined');
        });
    }

    public function claim(Request $request, string $restaurant, string $reward): Response
    {
        return $this->signedIn($request, $restaurant, 'loyalty-claim', function (Tenant $tenant, ?Branch $branch, string $locale, Customer $customer) use ($request, $reward): Response {
            $model = LoyaltyReward::query()->where('public_id', $reward)->where('status', RewardStatus::Active->value)->first();
            if ($model === null) {
                return $this->unavailable(404, $tenant);
            }
            try {
                $result = app(LoyaltyRewardService::class)->claim($customer, $model, $request->input('idempotency_key'));
            } catch (LoyaltyRejected $e) {
                return $this->landing($request, $tenant, $branch, $locale, $e->getMessage(), 409);
            }

            return redirect()->to(route('customer.loyalty.claim', ['restaurant' => $tenant->slug, 'claim' => $result->claim->public_id] + PublicPortal::query($branch)), 303);
        }, whileHidden: false);
    }

    public function voucher(Request $request, string $restaurant, string $claim): Response
    {
        return $this->private($this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($request, $claim): Response {
            $customer = ResolveCustomerSession::customer($request);
            if ($customer === null) {
                return $this->toSignIn($tenant, $branch);
            }
            $model = LoyaltyRewardClaim::query()->with(['reward.item', 'account'])->where('public_id', $claim)->first();
            if ($model === null || $model->account->customer_id !== $customer->id) {
                return $this->unavailable(404, $tenant);
            }

            return $this->view('customer.loyalty-claim', $tenant, $branch, $locale, [
                'claim' => $model,
                'code' => $model->status === ClaimStatus::Issued ? $model->plainCode() : null,
                'usable' => $model->isUsable(),
                'signedIn' => $customer,
            ]);
        }, whileHidden: true));
    }

    private function landing(Request $request, Tenant $tenant, ?Branch $branch, string $locale, ?string $error = null, int $status = 200): Response
    {
        $customer = ResolveCustomerSession::customer($request);
        $rewardsService = app(LoyaltyRewardService::class);
        $program = $rewardsService->claimingProgram($tenant);
        $account = $program && $customer ? LoyaltyAccount::query()->where('customer_id', $customer->id)->where('program_id', $program->id)->first() : null;
        $unit = $program?->unit();

        return $this->form($request, $tenant, 'customer.loyalty', $branch, $locale, [
            'program' => $program?->load('branches'),
            'rewards' => $program ? LoyaltyReward::query()->with(['item', 'image'])->where('program_id', $program->id)
                ->where('status', RewardStatus::Active->value)->orderBy('sort_order')->orderBy('required_units')->get() : collect(),
            'customer' => $customer,
            'account' => $account?->status->value === 'active' ? $account : null,
            'closed' => $account !== null && $account->status->value !== 'active',
            'balance' => $account && $unit ? app(LoyaltyLedgerService::class)->available($account, $unit) : 0,
            'unit' => $unit,
            'paused' => $program?->status->value === 'paused',
            'tokens' => $customer ? ['join' => $this->token($tenant, 'loyalty-join'), 'claim' => $this->token($tenant, 'loyalty-claim')] : [],
            'claimKey' => (string) Str::uuid(),
            'notice' => $request->query('done') === 'joined' ? __('Welcome! You are now a member.') : null,
        ], $error, $status, null);
    }

    /**
     * @param  \Closure(Tenant, ?Branch, string, Customer): Response  $action
     */
    private function signedIn(Request $request, string $restaurant, string $purpose, \Closure $action, bool $whileHidden = false): Response
    {
        return $this->private($this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($request, $purpose, $action): Response {
            $customer = ResolveCustomerSession::customer($request);
            if ($customer === null) {
                return $this->toSignIn($tenant, $branch);
            }
            if (($refused = $this->refuse($request, $tenant, $purpose)) !== null) {
                return $refused === 419
                    ? $this->landing($request, $tenant, $branch, $locale, __('This page was open too long or was already used. Please try again.'), 419)
                    : $this->unavailable($refused, $tenant);
            }

            return $action($tenant, $branch, $locale, $customer);
        }, $whileHidden));
    }

    private function toLanding(Tenant $tenant, ?Branch $branch, ?string $done = null): Response
    {
        return redirect()->to(route('customer.loyalty', ['restaurant' => $tenant->slug] + ($done !== null ? ['done' => $done] : []) + PublicPortal::query($branch)), 303);
    }

    private function toSignIn(Tenant $tenant, ?Branch $branch): Response
    {
        return redirect()->to(route('customer.account', ['restaurant' => $tenant->slug, 'return' => 'loyalty'] + PublicPortal::query($branch)), 303);
    }
}
