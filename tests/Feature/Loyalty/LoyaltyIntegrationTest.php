<?php

namespace Tests\Feature\Loyalty;

use App\Livewire\Tenant\Loyalty\LoyaltyProgramBuilder;
use App\Livewire\Tenant\Loyalty\PointsAwardForm;
use App\Livewire\Tenant\Loyalty\RewardRedeemer;
use App\Models\Customer\Customer;
use App\Models\Loyalty\LoyaltyAccount;
use App\Models\Loyalty\LoyaltyProgram;
use App\Models\Loyalty\LoyaltyRewardClaim;
use App\Services\Campaign\CampaignSelectionService;
use App\Services\Customer\CustomerPrivacyService;
use App\Services\Customer\CustomerService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 10 screens and links (ADR-0020): staff configuration, award and redeem screens and
 * JSON endpoints with their permissions; the customer portal (landing, join, claim, voucher);
 * the loyalty QR code and loyalty offers; data export and erasure; tenant isolation.
 */
class LoyaltyIntegrationTest extends TestCase
{
    use BuildsLoyalty, RefreshDatabase;

    private function actAs($r, $user): void
    {
        app(TenantContext::class)->set($r->tenant, $r->tenant->memberships()->where('user_id', $user->id)->first());
    }

    public function test_owner_builds_starts_and_manages_a_programme_from_the_screens(): void
    {
        $r = $this->livePortal('loyal-builder')['r'];

        // Without the plan feature the module is hidden and its pages refused.
        $this->setFeature($r, 'loyalty.points.enabled', false);
        $this->setFeature($r, 'loyalty.visits.enabled', false);
        $this->actingAs($r->owner)->get(route('tenant.loyalty.index', $r->tenant))->assertForbidden();
        $this->actingAs($r->owner)->get(route('tenant.dashboard', $r->tenant))->assertDontSee(route('tenant.loyalty.index', $r->tenant));

        $this->setFeature($r, 'loyalty.points.enabled', true);
        $this->actingAs($r->owner)->get(route('tenant.loyalty.index', $r->tenant))->assertOk()->assertSee('No loyalty programme yet');

        $this->actAs($r, $r->owner);
        Livewire::actingAs($r->owner)->test(LoyaltyProgramBuilder::class)
            ->set('name', 'Mama Points')->set('earning_rate', '2')->set('spend_unit', '1000')->set('example', '25000')
            ->assertSee('A purchase of TZS 25,000 earns 50 points.')
            ->set('program_type', 'visits')->call('save')->assertHasErrors('program_type')
            ->set('program_type', 'points')->set('expiry_days', '0')->call('save')->assertHasErrors('expiry_days')
            ->set('expiry_days', '')->call('save')->assertHasNoErrors()->assertRedirect(route('tenant.loyalty.index', $r->tenant));
        $program = LoyaltyProgram::acrossTenants()->sole();
        $this->assertSame(['draft', 2, '1000.00', null], [$program->status->value, $program->earning_rate, (string) $program->spend_unit, $program->expiry_days]);

        $this->actingAs($r->owner)->post(route('tenant.loyalty.programs.activate', [$r->tenant, $program]))->assertRedirect();
        $this->assertSame('active', $program->fresh()->status->value);
        $this->actingAs($r->owner)->post(route('tenant.loyalty.rewards.store', [$r->tenant, $program]), [
            'name' => 'Free chai', 'required_units' => '20', 'reward_type' => 'free_item', 'reward_item' => $this->itemId($r, 'Chai'),
        ])->assertRedirect(route('tenant.loyalty.index', $r->tenant));
        $this->actingAs($r->owner)->post(route('tenant.loyalty.rewards.store', [$r->tenant, $program]), [
            'name' => 'Half off', 'required_units' => '20', 'reward_type' => 'percentage', 'reward_value' => '150',
        ])->assertSessionHasErrors('reward_value');
        $this->actingAs($r->owner)->get(route('tenant.loyalty.index', $r->tenant))->assertOk()->assertSee('Free chai')->assertSee('Free Chai');

        // A second programme cannot go live while one runs.
        $this->actAs($r, $r->owner);
        Livewire::actingAs($r->owner)->test(LoyaltyProgramBuilder::class)->set('name', 'Second')->call('save')->assertHasNoErrors();
        $second = LoyaltyProgram::acrossTenants()->where('name', 'Second')->sole();
        $this->actingAs($r->owner)->post(route('tenant.loyalty.programs.activate', [$r->tenant, $second]))->assertSessionHas('error');

        // Marketing managers configure; cashiers and branch-limited managers do not.
        $cashier = $this->addMember($r->tenant, 'cashier')->user;
        $this->actingAs($cashier)->get(route('tenant.loyalty.programs.create', $r->tenant))->assertForbidden();
        $this->actingAs($cashier)->post(route('tenant.loyalty.programs.pause', [$r->tenant, $program]))->assertForbidden();
        $limited = $this->limitToBranches($this->addMember($r->tenant, 'marketing_manager'), [$r->branch])->user;
        $this->actingAs($limited)->get(route('tenant.loyalty.programs.edit', [$r->tenant, $program]))->assertForbidden();
        $this->assertSame(1, DB::table('activity_logs')->where('action', 'loyalty.program_activated')->count());
    }

    public function test_cashier_awards_with_the_form_and_the_json_endpoint(): void
    {
        ['r' => $r] = $this->loyaltyRestaurant('loyal-award', ['welcome_bonus' => '25']);
        $customer = $this->verifiedCustomer($r, 'award@example.com');
        $cashier = $this->addMember($r->tenant, 'cashier')->user;
        $code = $this->inTenant($r->tenant, fn () => app(CustomerService::class)->visitCode($customer));
        app()->forgetScopedInstances();

        $this->actAs($r, $cashier);
        Livewire::actingAs($cashier)->test(PointsAwardForm::class)
            ->set('lookup', $code)->call('find')->assertHasNoErrors()->assertSee('Not a member yet')
            ->set('receipt', 'A-1')->set('amount', '12,345')->call('award')
            ->assertHasNoErrors()->assertSee('Earned 123 points.')->assertSee('Bonus 25 points.');
        $account = $this->account($r, $customer);
        $this->assertSame(148, $account->points_balance);

        // JSON by membership number; the same receipt again is refused; replays are idempotent.
        $key = (string) Str::uuid();
        $post = fn (array $data, $user = null) => $this->actingAs($user ?? $cashier)->postJson(route('tenant.loyalty.award', $r->tenant), $data + [
            'membership_number' => $account->membership_number, 'branch' => $r->branch->public_id, 'receipt' => 'A-2', 'amount' => '1000', 'idempotency_key' => $key,
        ]);
        $post([])->assertCreated()->assertJson(['earned' => 10, 'bonus' => 0, 'balance' => 158, 'unit' => 'points']);
        $post([])->assertOk()->assertJson(['replayed' => true]);
        $post(['idempotency_key' => (string) Str::uuid()])->assertStatus(409)->assertJson(['reason' => 'duplicate_receipt']);
        $post(['membership_number' => '00000000', 'idempotency_key' => (string) Str::uuid()])->assertStatus(422)->assertJson(['reason' => 'customer']);
        $waiter = $this->addMember($r->tenant, 'waiter')->user;
        $post(['idempotency_key' => (string) Str::uuid(), 'receipt' => 'A-3'], $waiter)->assertForbidden();
        $this->assertSame(158, $account->fresh()->points_balance);
    }

    public function test_staff_redeem_reverse_adjust_and_void_from_the_screens(): void
    {
        ['r' => $r, 'program' => $program] = $this->loyaltyRestaurant('loyal-redeem');
        $customer = $this->verifiedCustomer($r, 'redeem@example.com');
        $this->earn($r, $customer, '100000');
        $reward = $this->reward($r, $program, ['required_units' => '300']);
        $claim = $this->claimReward($r, $customer, $reward)->claim;
        $code = $this->inTenant($r->tenant, fn () => $claim->fresh()->plainCode());
        $cashier = $this->addMember($r->tenant, 'cashier')->user;

        $this->actingAs($cashier)->get(route('tenant.loyalty.redeem.page', $r->tenant))->assertOk();
        $this->actAs($r, $cashier);
        Livewire::actingAs($cashier)->test(RewardRedeemer::class)
            ->set('code', $code)->call('checkCode')->assertHasNoErrors()->assertSee('TZS 5,000 off')->assertSee('Ready to use')
            ->set('receipt', 'RX-1')->call('redeem')->assertHasNoErrors()->assertSee('Reward redeemed.');
        $this->assertSame('redeemed', $claim->fresh()->status->value);
        Livewire::actingAs($cashier)->test(RewardRedeemer::class)->set('code', $code)->call('checkCode')->assertSee('Used');

        // Only loyalty.adjust may reverse; the manager reverses with a reason.
        $redemption = $claim->fresh()->redemption;
        $this->actingAs($cashier)->post(route('tenant.loyalty.redemptions.reverse', [$r->tenant, $redemption]), ['reason' => 'Wrong reward given'])->assertForbidden();
        $this->actingAs($r->owner)->post(route('tenant.loyalty.redemptions.reverse', [$r->tenant, $redemption]), ['reason' => 'Wrong reward given'])->assertSessionHas('status');
        $this->assertSame(1000, $this->balance($r, $customer));

        // JSON redeem of a second claim; the account page; adjust; void.
        $second = $this->claimReward($r, $customer, $reward)->claim;
        $this->actingAs($cashier)->postJson(route('tenant.loyalty.redeem', $r->tenant), [
            'code' => $this->inTenant($r->tenant, fn () => $second->fresh()->plainCode()), 'branch' => $r->branch->public_id, 'receipt' => 'RX-2', 'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated()->assertJson(['reward' => ['gives' => 'TZS 5,000 off']]);
        $third = $this->claimReward($r, $customer, $reward)->claim;
        $account = $this->account($r, $customer);
        $this->actingAs($r->owner)->get(route('tenant.loyalty.accounts.show', [$r->tenant, $account]))->assertOk()->assertSee($account->displayNumber())->assertSee('Adjust balance');
        $this->actingAs($r->owner)->post(route('tenant.loyalty.adjust', [$r->tenant, $account]), ['direction' => 'debit', 'units' => '500', 'reason' => 'Test', 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasErrors('reason');
        $this->actingAs($r->owner)->post(route('tenant.loyalty.adjust', [$r->tenant, $account]), ['direction' => 'debit', 'units' => '100', 'reason' => 'Double award last week', 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHas('status');
        $this->actingAs($cashier)->post(route('tenant.loyalty.adjust', [$r->tenant, $account]), ['units' => '100', 'reason' => 'Not allowed here', 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        $this->actingAs($r->owner)->post(route('tenant.loyalty.claims.void', [$r->tenant, $third]), ['reason' => 'Customer left early'])->assertSessionHas('status');
        $this->assertSame(['void', 600], [$third->fresh()->status->value, $this->balance($r, $customer)], '1000 − 300 (used) − 100 (adjusted); the cancelled 300 came back');
        $this->assertSame([], $this->reconcile($r, $customer));
    }

    public function test_customer_joins_claims_and_sees_the_voucher_on_the_portal(): void
    {
        ['r' => $r, 'program' => $program] = $this->loyaltyRestaurant('loyal-portal');
        $reward = $this->reward($r, $program, ['required_units' => '100']);
        $this->get(route('customer.loyalty', ['restaurant' => 'loyal-portal']))->assertOk()->assertSee('Mama Rewards')->assertSee('TZS 5,000 off')->assertSee('Sign in');
        $this->get(route('customer.loyalty.account', ['restaurant' => 'loyal-portal']))->assertStatus(303);

        $this->enableEmail();
        $cookies = $this->signIn('loyal-portal', 'portal@example.com');
        $customer = $this->customerByEmail($r, 'portal@example.com');
        $post = function (string $page, string $action, string $route, array $params = [], array $data = []) use ($cookies) {
            app()->forgetScopedInstances();
            $html = $this->withHeaders($this->phone())->withBrowser($cookies)->get($page);
            [$token, $nonce] = $this->formFrom($html, $action);
            app()->forgetScopedInstances();

            return $this->withHeaders($this->origin())->withBrowser($cookies + [config('customers.form_cookie') => $nonce])
                ->post(route($route, ['restaurant' => 'loyal-portal'] + $params), ['form_token' => $token] + $data);
        };
        $landing = route('customer.loyalty', ['restaurant' => 'loyal-portal']);

        $post($landing, '/loyalty/join', 'customer.loyalty.join')->assertStatus(303);
        $this->assertNotNull($this->account($r, $customer));
        $this->earn($r, $customer, '20000');
        app()->forgetScopedInstances();
        $this->withBrowser($cookies)->get($landing)->assertSee('200 points')->assertSee('Get this reward');

        // A form from another site is refused; the real form claims once.
        $this->withHeaders(['Origin' => 'https://evil.example'] + $this->phone())->withBrowser($cookies)
            ->post(route('customer.loyalty.claim.store', ['restaurant' => 'loyal-portal', 'reward' => $reward->public_id]), ['form_token' => 'x'])->assertForbidden();
        $html = (string) $this->withBrowser($cookies)->get($landing)->getContent();
        preg_match('/name="idempotency_key" value="([^"]+)"/', $html, $m);
        $claimed = $post($landing, '/loyalty/rewards/'.$reward->public_id.'/claim', 'customer.loyalty.claim.store', ['reward' => $reward->public_id], ['idempotency_key' => $m[1]]);
        $claimed->assertStatus(303);
        $claim = LoyaltyRewardClaim::acrossTenants()->sole();
        $this->assertSame(100, $this->balance($r, $customer));

        app()->forgetScopedInstances();
        $voucher = $this->withBrowser($cookies)->get((string) $claimed->headers->get('Location'));
        $code = $this->inTenant($r->tenant, fn () => $claim->fresh()->plainCode());
        $voucher->assertOk()->assertSee(substr($code, 0, 5))->assertHeader('Cache-Control', 'no-store, private');
        $this->withBrowser($cookies)->get(route('customer.loyalty.account', ['restaurant' => 'loyal-portal']))->assertOk()->assertSee('TZS 5,000 off');

        // Another customer cannot open this voucher.
        app()->forgetScopedInstances();
        $other = $this->signIn('loyal-portal', 'other@example.com');
        $this->withBrowser($other)->get(route('customer.loyalty.claim', ['restaurant' => 'loyal-portal', 'claim' => $claim->public_id]))->assertNotFound();
        // My account links to loyalty with the balance.
        $this->withBrowser($cookies)->get(route('customer.account', ['restaurant' => 'loyal-portal']))->assertSee('Your balance: 100 points');
    }

    public function test_loyalty_qr_code_and_members_only_offers(): void
    {
        ['r' => $r] = $this->loyaltyRestaurant('loyal-qr');
        $code = $this->qr($r, ['type' => 'loyalty', 'name' => 'Counter loyalty']);
        $this->withHeaders($this->phone())->get('/q/'.$code->public_token)->assertRedirect(route('customer.loyalty', ['restaurant' => 'loyal-qr']));

        $offer = $this->published($r, ['offer_type' => 'loyalty', 'name' => 'Members', 'title' => 'Members get 10%']);
        $member = $this->verifiedCustomer($r, 'member@example.com');
        $guest = $this->verifiedCustomer($r, 'guest@example.com');
        $quiet = $this->verifiedCustomer($r, 'quiet@example.com', marketing: false);
        $this->earn($r, $member, '1000');
        $this->earn($r, $quiet, '1000');
        $titles = fn (?Customer $c) => $this->inTenant($r->tenant, fn () => app(CampaignSelectionService::class)
            ->availableOffers($r->tenant, $r->branch, now(), $c?->fresh()))->pluck('title')->all();
        $this->assertSame(['Members get 10%'], $titles($member));
        $this->assertSame([], $titles($guest), 'members only');
        $this->assertSame([], $titles($quiet), 'personal offer: marketing consent needed');
        $this->assertSame([], $titles(null));
        $this->assertSame('verified', $offer->audience->value);
    }

    public function test_export_includes_loyalty_and_erasure_forfeits_and_closes(): void
    {
        ['r' => $r, 'program' => $program] = $this->loyaltyRestaurant('loyal-privacy');
        $customer = $this->verifiedCustomer($r, 'priv@example.com');
        $this->earn($r, $customer, '50000');
        $claim = $this->claimReward($r, $customer, $this->reward($r, $program, ['required_units' => '100']))->claim;

        $export = $this->inTenant($r->tenant, fn () => app(CustomerPrivacyService::class)->export($customer->fresh()));
        $this->assertSame(400, $export['loyalty'][0]['points'] ?? null);
        $this->assertSame(['earn', 'claim'], array_column($export['loyalty'][0]['history'], 'type'));
        $this->assertSame('issued', $export['loyalty'][0]['rewards'][0]['status']);

        $this->inTenant($r->tenant, fn () => app(CustomerPrivacyService::class)->erase($customer->fresh(), CustomerPrivacyService::BY_CUSTOMER));
        app()->forgetScopedInstances();
        $account = $this->account($r, $customer);
        $this->assertSame(['closed', 0], [$account->status->value, $account->points_balance]);
        $this->assertSame('void', $claim->fresh()->status->value);
        $this->assertSame(1, DB::table('loyalty_transactions')->where('transaction_type', 'forfeit')->count());
        $this->assertNull($claim->fresh()->refund_transaction_id, 'no refund into a closed account');
        $this->assertSame([], $this->reconcile($r, $customer));
    }

    public function test_another_restaurant_cannot_reach_accounts_rewards_or_codes(): void
    {
        ['r' => $a, 'program' => $programA] = $this->loyaltyRestaurant('loyal-iso-a');
        ['r' => $b] = $this->loyaltyRestaurant('loyal-iso-b');
        $customer = $this->verifiedCustomer($a, 'iso@example.com');
        $this->earn($a, $customer, '50000');
        $reward = $this->reward($a, $programA, ['required_units' => '100']);
        $claim = $this->claimReward($a, $customer, $reward)->claim;
        $code = $this->inTenant($a->tenant, fn () => $claim->fresh()->plainCode());
        $account = $this->account($a, $customer);

        $this->actingAs($b->owner)->get(route('tenant.loyalty.accounts.show', [$b->tenant, $account->public_id]))->assertNotFound();
        $this->actingAs($b->owner)->post(route('tenant.loyalty.claims.void', [$b->tenant, $claim->public_id]), ['reason' => 'Not mine at all'])->assertNotFound();
        $this->actingAs($b->owner)->get(route('tenant.loyalty.rewards.edit', [$b->tenant, $reward->public_id]))->assertNotFound();
        $this->actingAs($b->owner)->get(route('tenant.loyalty.accounts.show', [$a->tenant, $account]))->assertNotFound();
        $this->loyaltyRejected('not_found', fn () => $this->redeemReward($b, $code));
        $this->actingAs($b->owner)->postJson(route('tenant.loyalty.award', $b->tenant), [
            'membership_number' => $account->membership_number, 'branch' => $b->branch->public_id, 'receipt' => 'X1', 'amount' => '1000', 'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(422);
        $this->assertSame(1, LoyaltyAccount::acrossTenants()->count());
        $this->assertSame('issued', $claim->fresh()->status->value);
    }
}
