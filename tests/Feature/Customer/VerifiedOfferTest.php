<?php

namespace Tests\Feature\Customer;

use App\Exceptions\Campaign\CouponRejected;
use App\Exceptions\Customer\CustomerRejected;
use App\Models\Campaign\Campaign;
use App\Models\Campaign\Coupon;
use App\Models\Campaign\CouponRedemption;
use App\Models\Customer\Customer;
use App\Models\Customer\CustomerVisit;
use App\Services\Campaign\CampaignSelectionService;
use App\Services\Campaign\CouponIssuanceService;
use App\Services\Customer\CustomerService;
use App\Services\Customer\CustomerVisitService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 09 integration with the Phase 08 offers (ADR-0019 §12–14): verified-only and personal
 * offers, per-customer limits, consent, and the customer on vouchers, redemptions and visits.
 */
class VerifiedOfferTest extends TestCase
{
    use BuildsCustomers, RefreshDatabase;

    private function claimAs($r, Campaign $campaign, ?Customer $customer)
    {
        $voucher = $this->inTenant($r->tenant, fn () => app(CouponIssuanceService::class)->claim($campaign, $r->branch, null, $customer?->fresh()));
        app()->forgetScopedInstances();

        return $voucher;
    }

    private function refusedClaim($r, Campaign $campaign, ?Customer $customer, string $reason): void
    {
        try {
            $this->claimAs($r, $campaign, $customer);
            $this->fail('The claim was accepted; expected '.$reason);
        } catch (CouponRejected $e) {
            $this->assertSame($reason, $e->reason);
        }
    }

    public function test_a_verified_offer_is_refused_anonymously_and_claimed_after_sign_in(): void
    {
        $r = $this->livePortal('vo-verified')['r'];
        $campaign = $this->published($r, ['audience' => 'verified', 'title' => 'Members 10% off']);
        $this->enableEmail();

        $page = $this->withBrowser([])->withHeaders($this->phone())->get(route('customer.offers.show', ['restaurant' => 'vo-verified', 'campaign' => $campaign->public_id]));
        $page->assertOk()->assertSee('For verified customers')->assertSee('Sign in to claim')->assertSee('return=offers%2F'.$campaign->public_id, false);
        $this->assertStringNotContainsString('name="claim_token"', (string) $page->getContent());
        $this->refusedClaim($r, $campaign, null, 'identity_required');
        $this->assertSame(0, Coupon::acrossTenants()->count());

        // Sign in, coming back to the offer.
        app()->forgetScopedInstances();
        [, $cookies] = $this->requestCode('vo-verified', 'member@example.com');
        app()->forgetScopedInstances();
        $page = $this->withHeaders($this->phone())->withBrowser($cookies)->get(route('customer.verify', ['restaurant' => 'vo-verified', 'return' => 'offers/'.$campaign->public_id]));
        [$token, $nonce] = $this->formFrom($page, '/customer/verify/confirm');
        app()->forgetScopedInstances();
        $confirmed = $this->withHeaders($this->origin())->withBrowser($cookies + [config('customers.form_cookie') => $nonce])
            ->post(route('customer.verify.confirm', ['restaurant' => 'vo-verified']), ['form_token' => $token, 'code' => $this->lastCode('member@example.com'), 'privacy' => '1', 'return' => 'offers/'.$campaign->public_id]);
        $this->assertSame(url('/r/vo-verified/offers/'.$campaign->public_id).'?branch=main', $confirmed->headers->get('Location'));
        $cookies[config('customers.session.cookie')] = $this->cookieFrom($confirmed, config('customers.session.cookie'));

        app()->forgetScopedInstances();
        $this->withBrowser($cookies);
        $claim = $this->claimOverHttp('vo-verified', $campaign, cookies: $cookies);
        $claim->assertStatus(303);
        $customer = $this->customerByEmail($r, 'member@example.com');
        $coupon = Coupon::acrossTenants()->sole();
        $this->assertSame($customer->id, $coupon->customer_id);
        $this->assertSame(1, DB::table('engagement_events')->where('event_type', 'coupon_claim')->where('customer_id', $customer->id)->count());

        // The voucher is listed in the account and the vouchers page, without the link token.
        app()->forgetScopedInstances();
        $this->withBrowser($cookies)->get(route('customer.account', ['restaurant' => 'vo-verified']))->assertSee('My vouchers')->assertSee('Members 10% off');
        app()->forgetScopedInstances();
        $this->withBrowser($cookies)->get(route('customer.vouchers', ['restaurant' => 'vo-verified']))->assertOk()->assertSee('Members 10% off');
        // Another restaurant's verified customer is nobody here.
        $b = $this->livePortal('vo-verified-b', 'Other')['r'];
        $stranger = $this->verifiedCustomer($b, 'member@example.com');
        $this->refusedClaim($r, $campaign, $stranger, 'identity_required');
    }

    public function test_the_per_customer_limit_holds_across_browsers(): void
    {
        $r = $this->livePortal('vo-limit')['r'];
        // A limit forces the verified audience.
        $campaign = $this->published($r, ['audience' => 'anyone', 'per_customer_limit' => '2']);
        $this->assertSame('verified', $campaign->fresh()->audience->value);
        $this->assertSame(2, (int) DB::table('campaign_limits')->where('campaign_id', $campaign->id)->value('per_customer_limit'));

        $this->enableEmail();
        $phoneA = $this->signIn('vo-limit', 'limit@example.com');
        $this->travel(61)->seconds();
        app()->forgetScopedInstances();
        $phoneB = $this->signIn('vo-limit', 'limit@example.com');

        app()->forgetScopedInstances();
        $this->withBrowser($phoneA);
        $this->claimOverHttp('vo-limit', $campaign, cookies: $phoneA)->assertStatus(303);
        app()->forgetScopedInstances();
        $this->withBrowser($phoneB);
        $this->claimOverHttp('vo-limit', $campaign, cookies: $phoneB)->assertStatus(303);
        // The limit is reached: the offer page no longer offers the claim, the service refuses.
        app()->forgetScopedInstances();
        $page = $this->withBrowser($phoneA)->withHeaders($this->phone())->get(route('customer.offers.show', ['restaurant' => 'vo-limit', 'campaign' => $campaign->public_id]));
        $page->assertOk();
        $this->assertStringNotContainsString('name="claim_token"', (string) $page->getContent());
        $this->assertSame(2, Coupon::acrossTenants()->count());
        $customer = $this->customerByEmail($r, 'limit@example.com');
        $this->refusedClaim($r, $campaign, $customer, 'customer_limit');

        // A voided voucher frees a place; another customer has their own allowance.
        Coupon::acrossTenants()->orderBy('id')->limit(1)->update(['status' => 'void']);
        $this->claimAs($r, $campaign, $customer);
        $this->claimAs($r, $campaign, $this->verifiedCustomer($r, 'other@example.com'));
        $this->assertSame(4, Coupon::acrossTenants()->count());
    }

    public function test_welcome_returning_and_birthday_offers_select_the_right_customers(): void
    {
        $r = $this->livePortal('vo-personal')['r'];
        $welcome = $this->published($r, ['offer_type' => 'welcome', 'name' => 'Welcome', 'title' => 'Welcome gift']);
        $returning = $this->published($r, ['offer_type' => 'returning', 'name' => 'Back', 'title' => 'Welcome back']);
        $birthday = $this->published($r, ['offer_type' => 'birthday', 'name' => 'Bday', 'title' => 'Happy birthday']);
        foreach ([$welcome, $returning, $birthday] as $campaign) {
            $this->assertSame('verified', $campaign->audience->value);
            $this->assertSame('active', $campaign->status->value);
        }
        $this->assertSame(1, (int) DB::table('campaign_limits')->where('campaign_id', $welcome->id)->value('per_customer_limit'));

        $new = $this->verifiedCustomer($r, 'new@example.com');
        $old = $this->verifiedCustomer($r, 'old@example.com');
        $noConsent = $this->verifiedCustomer($r, 'quiet@example.com', marketing: false);
        Customer::acrossTenants()->whereKey($old->id)->update(['registered_at' => now()->subDays(40)]);

        // Anonymous visitors do not even see personal offers.
        $titles = fn (?Customer $c) => $this->inTenant($r->tenant, fn () => app(CampaignSelectionService::class)
            ->availableOffers($r->tenant, $r->branch, now(), $c?->fresh()))->pluck('title')->all();
        $this->assertSame([], $titles(null));
        $this->assertSame(['Welcome gift'], $titles($new));
        $this->assertSame([], $titles($old));
        $this->assertSame([], $titles($noConsent));
        $this->refusedClaim($r, $welcome, $noConsent, 'consent');

        // Welcome: once.
        $this->claimAs($r, $welcome, $new);
        $this->refusedClaim($r, $welcome, $new, 'customer_limit');
        $this->refusedClaim($r, $welcome, $old, 'not_new');

        // Returning: after a recorded visit (not a scan).
        $this->refusedClaim($r, $returning, $old, 'not_returning');
        $this->inTenant($r->tenant, fn () => app(CustomerVisitService::class)->record($old->fresh(), $r->branch,
            ['receipt' => 'RET-1', 'amount' => '5000', 'idempotency_key' => (string) Str::uuid()], $r->owner));
        $this->claimAs($r, $returning, $old);

        // Birthday: within 7 days, with the birthday saved at least 30 days before.
        $today = now()->setTimezone($r->tenant->timezone);
        $soon = $today->copy()->addDays(3);
        Customer::acrossTenants()->whereKey($old->id)->update(['birth_month' => $soon->month, 'birth_day' => $soon->day, 'birthday_set_at' => now()->subDays(5)]);
        $this->refusedClaim($r, $birthday, $old, 'not_birthday');
        Customer::acrossTenants()->whereKey($old->id)->update(['birthday_set_at' => now()->subDays(60)]);
        $this->claimAs($r, $birthday, $old);
        $this->refusedClaim($r, $birthday, $old, 'customer_limit');
        $far = $today->copy()->addDays(20);
        Customer::acrossTenants()->whereKey($new->id)->update(['birth_month' => $far->month, 'birth_day' => $far->day, 'birthday_set_at' => now()->subDays(60)]);
        $this->refusedClaim($r, $birthday, $new, 'not_birthday');
        // Next year the birthday offer can be claimed again.
        $this->travel(365)->days();
        Campaign::acrossTenants()->whereKey($birthday->id)->update(['ends_at' => now()->addDays(30)]);
        $this->claimAs($r, $birthday, $old);
    }

    public function test_withdrawing_consent_hides_personal_offers_but_keeps_issued_vouchers(): void
    {
        $r = $this->livePortal('vo-consent')['r'];
        $welcome = $this->published($r, ['offer_type' => 'welcome', 'title' => 'Welcome gift']);
        $customer = $this->verifiedCustomer($r, 'w@example.com');
        $voucher = $this->claimAs($r, $welcome, $customer);

        $this->inTenant($r->tenant, fn () => app(CustomerService::class)->setMarketingConsent($customer, false));
        $this->assertSame([], $this->inTenant($r->tenant, fn () => app(CampaignSelectionService::class)->availableOffers($r->tenant, $r->branch, now(), $customer->fresh()))->all());
        $this->redeem($r, $voucher->code);
        $this->assertSame('redeemed', $voucher->coupon->fresh()->status->value);
    }

    public function test_a_redemption_by_a_verified_customer_is_one_visit(): void
    {
        $r = $this->livePortal('vo-redeem')['r'];
        $campaign = $this->published($r, ['audience' => 'verified']);
        $customer = $this->verifiedCustomer($r, 'redeem@example.com');
        $voucher = $this->claimAs($r, $campaign, $customer);

        $key = (string) Str::uuid();
        $this->redeem($r, $voucher->code, ['receipt' => 'INV-55', 'amount' => '30000', 'idempotency_key' => $key]);
        $replay = $this->redeem($r, $voucher->code, ['receipt' => 'INV-55', 'amount' => '30000', 'idempotency_key' => $key]);
        $this->assertTrue($replay->replayed);

        $redemption = CouponRedemption::acrossTenants()->sole();
        $this->assertSame($customer->id, $redemption->customer_id);
        $visit = CustomerVisit::acrossTenants()->sole();
        $this->assertSame(['redemption', $redemption->id, 'INV-55', '30000.00'], [$visit->source->value, $visit->coupon_redemption_id, $visit->receipt_reference, (string) $visit->purchase_amount]);
        // Staff cannot record the same receipt again as a visit.
        try {
            $this->inTenant($r->tenant, fn () => app(CustomerVisitService::class)->record($customer->fresh(), $r->branch,
                ['receipt' => 'inv 55', 'amount' => '1', 'idempotency_key' => (string) Str::uuid()], $r->owner));
            $this->fail('duplicate receipt accepted');
        } catch (CustomerRejected $e) {
            $this->assertSame('duplicate_receipt', $e->reason);
        }

        // An anonymous voucher redeemed: no visit.
        $anyone = $this->published($r, ['name' => 'Open', 'title' => 'Open offer']);
        $this->redeem($r, $this->claim($r, $anyone, $r->branch)->code);
        $this->assertSame(1, CustomerVisit::acrossTenants()->count());

        // The database refuses another restaurant's customer on a voucher.
        $b = $this->livePortal('vo-redeem-b', 'Other')['r'];
        $stranger = $this->verifiedCustomer($b, 'x@example.com');
        $this->expectException(QueryException::class);
        Coupon::acrossTenants()->whereKey($voucher->coupon->id)->update(['customer_id' => $stranger->id]);
    }

    public function test_signing_in_links_the_scanning_browser_but_not_earlier_vouchers(): void
    {
        $live = $this->livePortal('vo-link');
        $r = $live['r'];
        $campaign = $this->published($r, ['title' => 'Open offer']);
        $qr = $this->tableCode($live);
        $this->enableEmail();

        $scan = $this->withBrowser([])->withHeaders($this->phone())->get('/q/'.$qr->public_token);
        $visitorCookie = collect($scan->headers->getCookies())->first(fn ($c) => str_contains($c->getName(), 'visitor'));
        $cookies = $visitorCookie ? [$visitorCookie->getName() => $visitorCookie->getValue()] : [];
        $this->assertNotSame([], $cookies, 'the scan set a visitor cookie');
        app()->forgetScopedInstances();
        $this->withBrowser($cookies);
        $this->claimOverHttp('vo-link', $campaign, cookies: $cookies)->assertStatus(303);

        app()->forgetScopedInstances();
        $cookies = $this->signIn('vo-link', 'link@example.com', cookies: $cookies);
        $customer = $this->customerByEmail($r, 'link@example.com');
        $this->assertSame($customer->id, DB::table('visitor_sessions')->value('customer_id'));
        $this->assertNull(Coupon::acrossTenants()->sole()->customer_id);

        // Later scans by this browser carry the customer.
        app()->forgetScopedInstances();
        $this->withBrowser($cookies)->withHeaders($this->phone())->get('/q/'.$qr->public_token);
        $this->assertSame($customer->id, DB::table('qr_scan_events')->orderByDesc('id')->value('customer_id'));
    }
}
