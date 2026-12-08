<?php

namespace Tests\Feature\Campaign;

use App\Enums\Campaign\CampaignAudience;
use App\Exceptions\Qr\QrRuleViolation;
use App\Models\Campaign\Campaign;
use App\Models\Campaign\CampaignLimit;
use App\Models\Campaign\Coupon;
use App\Models\Qr\EngagementEvent;
use App\Services\Campaign\CampaignService;
use App\Services\Campaign\ClaimToken;
use App\Services\Campaign\VoucherCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Phase 08 public offers, claims and private vouchers (SRS §09.3; ADR-0018 §5–8, §13, §16–18). */
class OfferPortalTest extends TestCase
{
    use BuildsCampaigns, RefreshDatabase;

    private function voucherUrl(TestResponse $claim): string
    {
        $claim->assertStatus(303);
        $this->assertSame('no-store, private', $claim->headers->get('Cache-Control'));

        return (string) $claim->headers->get('Location');
    }

    private function codeOn(TestResponse $page): string
    {
        $this->assertSame(1, preg_match('/([0-9A-HJKMNP-TV-Z]{5}-[0-9A-HJKMNP-TV-Z]{5})/', (string) $page->getContent(), $m), 'code shown');

        return $m[1];
    }

    public function test_customer_lists_opens_and_claims_an_offer_and_the_cashier_redeems_it(): void
    {
        $live = $this->livePortal('offers-flow');
        $r = $live['r'];
        $campaign = $this->published($r, ['title' => 'Lunch 20% off', 'terms' => 'One per table.']);
        $this->draft($r, ['name' => 'Hidden draft', 'title' => 'Secret draft offer']);

        $this->get(route('customer.restaurant', ['restaurant' => 'offers-flow']))->assertOk()->assertSee('1 offer available today');
        $this->get(route('customer.offers', ['restaurant' => 'offers-flow']))->assertOk()->assertSee('Lunch 20% off')->assertDontSee('Secret draft offer');

        $claim = $this->claimOverHttp('offers-flow', $campaign);
        $url = $this->voucherUrl($claim);
        $this->assertStringContainsString('/r/offers-flow/voucher/', $url);
        $cookie = collect($claim->headers->getCookies())->first(fn ($c) => $c->getName() === config('campaigns.vouchers_cookie'));
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('/r/offers-flow', $cookie->getPath());

        $page = $this->get($url)->assertOk()->assertSee('Lunch 20% off')->assertSee('One per table.');
        $this->assertSame('no-referrer', $page->headers->get('Referrer-Policy'));
        $this->assertStringContainsString('noindex', (string) $page->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $code = $this->codeOn($page);

        // The "My vouchers" list comes from the HttpOnly cookie.
        $this->withUnencryptedCookies([config('campaigns.vouchers_cookie') => $cookie->getValue()])
            ->get(route('customer.vouchers', ['restaurant' => 'offers-flow']))->assertOk()->assertSee('Lunch 20% off');

        $this->assertSame(1, EngagementEvent::acrossTenants()->where('tenant_id', $r->tenant->id)->where('event_type', 'offer_view')->where('subject_id', $campaign->id)->count());
        $this->assertSame(1, EngagementEvent::acrossTenants()->where('tenant_id', $r->tenant->id)->where('event_type', 'coupon_claim')->count());

        $result = $this->redeem($r, $code, ['amount' => '16000']);
        $this->assertSame('3200.00', (string) $result->redemption->discount_amount);

        // Once redeemed the page no longer shows the code.
        $this->get($url)->assertOk()->assertDontSee($code)->assertSee('This voucher has been used.');
    }

    public function test_voucher_codes_are_never_stored_in_plain_text_and_the_page_needs_its_token(): void
    {
        $live = $this->livePortal('offers-private');
        $r = $live['r'];
        $campaign = $this->published($r);
        $url = $this->voucherUrl($this->claimOverHttp('offers-private', $campaign));
        $code = $this->codeOn($this->get($url));
        $plain = str_replace('-', '', $code);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $row = (array) DB::table('coupons')->first();
        $this->assertNotContains($plain, $row);
        $this->assertNotContains($code, $row);
        $this->assertNotContains($query['t'], $row);
        $this->assertSame(VoucherCode::hash($r->tenant->id, $plain), $row['code_hash']);
        $this->assertSame(hash('sha256', $query['t']), $row['access_token_hash']);
        $this->assertSame(substr($plain, -4), $row['code_suffix']);
        foreach (DB::table('activity_logs')->get() as $log) {
            $this->assertStringNotContainsString($plain, json_encode($log));
        }

        $base = strtok($url, '?');
        $this->get($base)->assertNotFound();
        $this->get($base.'?t='.str_repeat('a', 40))->assertNotFound();
        $other = $this->livePortal('offers-private-other');
        $this->get(str_replace('/r/offers-private/', '/r/offers-private-other/', $url))->assertNotFound();

        // Staff screens show only the masked code.
        app()->forgetScopedInstances();
        $this->actingAs($r->owner)->get($this->tenantUrl($r->tenant, '/campaigns/'.$campaign->public_id))->assertOk()->assertDontSee($code);
    }

    public function test_claims_need_this_site_a_fresh_token_and_respect_the_quota(): void
    {
        $live = $this->livePortal('offers-claim');
        $r = $live['r'];
        $campaign = $this->published($r, ['max_claims' => '2']);
        $claimUrl = route('customer.offers.claim', ['restaurant' => 'offers-claim', 'campaign' => $campaign->public_id]);

        // From another site.
        $this->claimOverHttp('offers-claim', $campaign, ['Origin' => 'https://evil.example'])->assertForbidden();
        // No Origin and no Referer.
        $this->withHeaders($this->phone())->post($claimUrl, ['claim_token' => 'x'])->assertForbidden();

        // Missing, forged, reused or expired tokens.
        $origin = ['Origin' => rtrim((string) config('app.url'), '/')];
        $nonce = ClaimToken::nonce();
        $this->withHeaders($origin)->withUnencryptedCookies([config('campaigns.claim_cookie') => $nonce])->post($claimUrl, ['claim_token' => ''])->assertStatus(419);
        $token = ClaimToken::issue($r->tenant->id, $campaign->public_id, $nonce);
        $this->withHeaders($origin)->withUnencryptedCookies([config('campaigns.claim_cookie') => ClaimToken::nonce()])->post($claimUrl, ['claim_token' => $token])->assertStatus(419);
        $this->withHeaders($origin)->withUnencryptedCookies([config('campaigns.claim_cookie') => $nonce])->post($claimUrl, ['claim_token' => $token])->assertStatus(303);
        $this->withHeaders($origin)->withUnencryptedCookies([config('campaigns.claim_cookie') => $nonce])->post($claimUrl, ['claim_token' => $token])->assertStatus(419);
        $stale = ClaimToken::issue($r->tenant->id, $campaign->public_id, $nonce);
        $this->travel(16)->minutes();
        $this->withHeaders($origin)->withUnencryptedCookies([config('campaigns.claim_cookie') => $nonce])->post($claimUrl, ['claim_token' => $stale])->assertStatus(419);
        $this->travelBack();

        // The second claim takes the last voucher; the third is refused and the page says so.
        $this->voucherUrl($this->claimOverHttp('offers-claim', $campaign));
        $this->get(route('customer.offers.show', ['restaurant' => 'offers-claim', 'campaign' => $campaign->public_id]))->assertOk()->assertDontSee('name="claim_token"', false);
        $late = ClaimToken::issue($r->tenant->id, $campaign->public_id, $nonce);
        $this->withHeaders($origin)->withUnencryptedCookies([config('campaigns.claim_cookie') => $nonce])->post($claimUrl, ['claim_token' => $late])->assertStatus(409);
        $this->assertSame(2, CampaignLimit::acrossTenants()->where('campaign_id', $campaign->id)->value('claimed_count'));
        $this->assertSame(2, Coupon::acrossTenants()->where('campaign_id', $campaign->id)->count());
    }

    public function test_one_voucher_per_browser_is_a_convenience_and_claims_are_rate_limited(): void
    {
        $live = $this->livePortal('offers-browser');
        $r = $live['r'];
        $campaign = $this->published($r, ['max_claims' => '100']);

        $first = $this->claimOverHttp('offers-browser', $campaign);
        $url = $this->voucherUrl($first);
        $cookie = collect($first->headers->getCookies())->first(fn ($c) => $c->getName() === config('campaigns.vouchers_cookie'))->getValue();

        // Same browser: the same voucher again, no new claim.
        $again = $this->claimOverHttp('offers-browser', $campaign, [], [config('campaigns.vouchers_cookie') => $cookie]);
        $this->assertSame($url, $this->voucherUrl($again));
        $this->assertSame(1, Coupon::acrossTenants()->where('campaign_id', $campaign->id)->count());

        // A tampered cookie is ignored, never trusted.
        $this->claimOverHttp('offers-browser', $campaign, [], [config('campaigns.vouchers_cookie') => 'nonsense,'.str_repeat('Z', 26).'.'.str_repeat('a', 40)])->assertStatus(303);
        $this->assertSame(2, Coupon::acrossTenants()->where('campaign_id', $campaign->id)->count());

        // 10 claim posts per minute per address (the two above count).
        $statuses = [];
        for ($i = 0; $i < 9; $i++) {
            $statuses[] = $this->withHeaders(['Origin' => rtrim((string) config('app.url'), '/')])
                ->post(route('customer.offers.claim', ['restaurant' => 'offers-browser', 'campaign' => $campaign->public_id]), ['claim_token' => 'x'])->status();
        }
        $this->assertContains(429, $statuses);
    }

    public function test_hidden_offers_paused_ended_restricted_and_verified_only(): void
    {
        $live = $this->livePortal('offers-hidden');
        $r = $live['r'];
        $campaign = $this->published($r, ['title' => 'Weekend 10%']);
        $show = route('customer.offers.show', ['restaurant' => 'offers-hidden', 'campaign' => $campaign->public_id]);
        $url = $this->voucherUrl($this->claimOverHttp('offers-hidden', $campaign));

        $this->inTenant($r->tenant, fn () => app(CampaignService::class)->pause($campaign, $r->owner));
        app()->forgetScopedInstances();
        $this->get($show)->assertNotFound();
        $this->get(route('customer.offers', ['restaurant' => 'offers-hidden']))->assertOk()->assertDontSee('Weekend 10%');
        // A voucher claimed before the pause stays usable.
        $this->codeOn($this->get($url));

        $this->inTenant($r->tenant, fn () => app(CampaignService::class)->resume($campaign->fresh(), $r->owner));
        app()->forgetScopedInstances();
        $this->get($show)->assertOk();

        // Another restaurant's offer is not found under this one.
        $other = $this->livePortal('offers-hidden-other');
        $foreign = $this->published($other['r']);
        $this->get(route('customer.offers.show', ['restaurant' => 'offers-hidden', 'campaign' => $foreign->public_id]))->assertNotFound();

        // A restricted subscription hides offers and blocks claims, but the voucher remains.
        $this->restrict($r);
        $this->get($show)->assertStatus(503);
        $this->get(route('customer.offers', ['restaurant' => 'offers-hidden']))->assertStatus(503);
        $this->codeOn($this->get($url));

        // An offer for verified customers cannot be published until Phase 09 exists.
        $this->assertFalse(CampaignAudience::Verified->isEnabled());
        $this->assertSame(0, Campaign::acrossTenants()->where('audience', '!=', 'anyone')->count());
    }

    public function test_an_offer_qr_code_opens_the_offer_while_it_runs_and_the_menu_after(): void
    {
        $live = $this->livePortal('offers-qr');
        $r = $live['r'];
        $campaign = $this->published($r);
        $code = $this->qr($r, ['type' => 'campaign', 'campaign' => $campaign->public_id, 'name' => 'Window poster']);
        $this->assertSame($campaign->id, $code->campaign_id);

        $this->withHeaders($this->phone())->get(route('customer.qr', $code->public_token))
            ->assertRedirect(route('customer.offers.show', ['restaurant' => 'offers-qr', 'campaign' => $campaign->public_id]));

        $this->inTenant($r->tenant, fn () => app(CampaignService::class)->end($campaign, $r->owner));
        app()->forgetScopedInstances();
        $this->withHeaders($this->phone())->get(route('customer.qr', $code->public_token))
            ->assertRedirect(route('customer.menu', ['restaurant' => 'offers-qr', 'menu' => $live['menu']->public_id, 'branch' => $r->branch->slug]));

        // New codes cannot point at an offer that has ended.
        $this->expectException(QrRuleViolation::class);
        $this->qr($r, ['type' => 'campaign', 'campaign' => $campaign->public_id, 'name' => 'Too late']);
    }
}
