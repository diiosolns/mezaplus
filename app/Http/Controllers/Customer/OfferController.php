<?php

namespace App\Http\Controllers\Customer;

use App\Enums\Campaign\CouponStatus;
use App\Enums\Qr\EngagementEventType;
use App\Enums\Tenancy\BranchStatus;
use App\Exceptions\Campaign\CouponRejected;
use App\Models\Campaign\Campaign;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Billing\FeatureAccessService;
use App\Services\Campaign\CampaignEligibilityService;
use App\Services\Campaign\CampaignSelectionService;
use App\Services\Campaign\ClaimToken;
use App\Services\Campaign\CouponIssuanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public offers and vouchers (SRS §09.3, ADR-0018 §5–8, §13):
 *
 * - GET  /r/{restaurant}/offers, /offers/{campaign}: running offers of the restaurant (and
 *   branch). Hidden (404) when the plan has no campaigns, including a restricted subscription.
 * - POST /r/{restaurant}/offers/{campaign}/claim: the only form on the portal. Protected by a
 *   signed, single-use, 15-minute token bound to a nonce cookie, an Origin/Referer check and a
 *   rate limit (no session, no CSRF middleware). One active voucher per browser per offer is a
 *   convenience, not a guarantee: the quota is the real limit.
 * - GET  /r/{restaurant}/voucher/{publicId}?t={token}: the holder's private page; the token is
 *   stored only as a hash. Without it the page is a 404. Never cached, never indexed, and the
 *   token is not leaked in the Referer.
 * - GET  /r/{restaurant}/vouchers: this browser's vouchers, from an HttpOnly cookie.
 * Both voucher pages stay reachable while a restricted subscription hides the menu.
 */
class OfferController extends PortalController
{
    public function index(Request $request, string $restaurant): Response
    {
        return $this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale): Response {
            $offers = app(CampaignSelectionService::class)->availableOffers($tenant, $branch, now());
            if (! $this->campaignsEnabled($tenant)) {
                return $this->unavailable(404, $tenant);
            }

            return $this->view('customer.offers', $tenant, $branch, $locale, [
                'offers' => $offers,
                'offerCount' => $offers->count(),
                'claimable' => $offers->mapWithKeys(fn (Campaign $c): array => [$c->id => app(CampaignEligibilityService::class)->evaluate($c, $tenant, $branch, now())])->all(),
            ]);
        });
    }

    public function show(Request $request, string $restaurant, string $campaign): Response
    {
        return $this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($request, $campaign): Response {
            $offer = app(CampaignSelectionService::class)->find($tenant, $campaign, now());
            if ($offer === null) {
                return $this->unavailable(404, $tenant);
            }

            $this->tracking->recordView($tenant, $branch, EngagementEventType::OfferView, 'campaign', $offer->id, $request);

            return $this->offerPage($request, $tenant, $branch, $locale, $offer);
        });
    }

    public function claim(Request $request, string $restaurant, string $campaign): Response
    {
        return $this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($request, $campaign): Response {
            if (! $this->sameOrigin($request)) {
                return $this->unavailable(403, $tenant);
            }

            $offer = app(CampaignSelectionService::class)->find($tenant, $campaign, now());
            if ($offer === null) {
                return $this->unavailable(404, $tenant);
            }

            // Convenience: this browser already holds a usable voucher for the offer.
            foreach ($this->browserVouchers($request) as [$publicId, $token]) {
                $held = app(CouponIssuanceService::class)->forHolder($publicId, $token);
                if ($held !== null && $held->campaign_id === $offer->id && $held->isUsableAt(now())) {
                    return $this->toVoucher($tenant, $held->public_id, $token);
                }
            }

            $problem = ClaimToken::consume($request->input('claim_token'), $tenant->id, $offer->public_id, $request->cookie((string) config('campaigns.claim_cookie')));
            if ($problem !== null) {
                return $this->offerPage($request, $tenant, $branch, $locale, $offer, __('This page was open too long or was already used. Please try again.'), 419);
            }

            try {
                $voucher = app(CouponIssuanceService::class)->claim($offer, $branch, $this->tracking->currentVisitorId($tenant, $request));
            } catch (CouponRejected $e) {
                return $this->offerPage($request, $tenant, $branch, $locale, $offer, $e->getMessage(), 409);
            }

            $this->rememberVoucher($request, $tenant, $voucher->coupon->public_id, $voucher->token);

            return $this->toVoucher($tenant, $voucher->coupon->public_id, $voucher->token);
        });
    }

    public function voucher(Request $request, string $restaurant, string $voucher): Response
    {
        $response = $this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($request, $voucher): Response {
            $issuance = app(CouponIssuanceService::class);
            $coupon = $issuance->forHolder($voucher, (string) $request->query('t', ''));
            if ($coupon === null) {
                return $this->unavailable(404, $tenant);
            }

            $coupon->load(['campaign.reward.rewardItem', 'campaign.rules', 'campaign.schedules', 'campaign.branches']);
            $status = $coupon->effectiveStatus();

            return $this->view('customer.voucher', $tenant, $branch, $locale, [
                'coupon' => $coupon,
                'campaign' => $coupon->campaign,
                'status' => $status,
                // The code is shown only while it can still be used (ADR-0018 §7).
                'code' => $status === CouponStatus::Claimed ? $issuance->revealCode($coupon) : null,
            ]);
        }, whileHidden: true);

        return $this->private($response);
    }

    public function vouchers(Request $request, string $restaurant): Response
    {
        $response = $this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($request): Response {
            $issuance = app(CouponIssuanceService::class);
            $held = [];
            foreach ($this->browserVouchers($request) as [$publicId, $token]) {
                $coupon = $issuance->forHolder($publicId, $token);
                if ($coupon !== null) {
                    $held[] = ['coupon' => $coupon->load('campaign'), 'token' => $token, 'status' => $coupon->effectiveStatus()];
                }
            }

            return $this->view('customer.vouchers', $tenant, $branch, $locale, ['held' => array_reverse($held)]);
        }, whileHidden: true);

        return $this->private($response);
    }

    private function offerPage(Request $request, Tenant $tenant, ?Branch $branch, string $locale, Campaign $offer, ?string $error = null, int $status = 200): Response
    {
        $offer->loadMissing(['reward.rewardItem', 'rules', 'schedules', 'limits', 'banner', 'branches', 'menuItems', 'categories']);
        $eligibility = app(CampaignEligibilityService::class)->evaluate($offer, $tenant, $branch, now());

        $cookieName = (string) config('campaigns.claim_cookie');
        $nonce = $request->cookie($cookieName);
        if (! ClaimToken::isWellFormedNonce($nonce)) {
            $nonce = ClaimToken::nonce();
        }
        Cookie::queue(Cookie::make($cookieName, $nonce, 30, '/r/'.$tenant->slug, null, $request->isSecure(), true, false, 'lax'));

        $response = $this->view('customer.offer', $tenant, $branch, $locale, [
            'offer' => $offer,
            'eligibility' => $eligibility,
            'claimToken' => ClaimToken::issue($tenant->id, $offer->public_id, $nonce),
            'error' => $error,
            'offerBranches' => $offer->branches->where('status', BranchStatus::Active)->values(),
        ]);
        $response->setStatusCode($status);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function campaignsEnabled(Tenant $tenant): bool
    {
        $features = app(FeatureAccessService::class);

        return $features->enabled($tenant, 'campaigns.enabled') && $features->enabled($tenant, 'coupons.enabled');
    }

    /** The form must come from this site (Origin, or Referer when a browser omits Origin). */
    private function sameOrigin(Request $request): bool
    {
        $expected = $request->getSchemeAndHttpHost();
        $origin = $request->headers->get('Origin');
        if (is_string($origin) && $origin !== '' && $origin !== 'null') {
            return hash_equals($expected, rtrim($origin, '/'));
        }
        $referer = $request->headers->get('Referer');

        return is_string($referer) && str_starts_with($referer, $expected.'/');
    }

    /** @return list<array{0: string, 1: string}> public id and token pairs, newest last */
    private function browserVouchers(Request $request): array
    {
        $raw = $request->cookie((string) config('campaigns.vouchers_cookie'));
        if (! is_string($raw) || strlen($raw) > 1000) {
            return [];
        }
        $pairs = [];
        foreach (explode(',', $raw) as $entry) {
            if (preg_match('/^([0-9A-Z]{26})\.([0-9A-Za-z]{40})$/', $entry, $m) === 1) {
                $pairs[] = [$m[1], $m[2]];
            }
        }

        return array_slice($pairs, -(int) config('campaigns.vouchers_per_browser', 10));
    }

    private function rememberVoucher(Request $request, Tenant $tenant, string $publicId, string $token): void
    {
        $entries = array_map(fn (array $p): string => $p[0].'.'.$p[1], $this->browserVouchers($request));
        $entries[] = $publicId.'.'.$token;
        $entries = array_slice($entries, -(int) config('campaigns.vouchers_per_browser', 10));
        Cookie::queue(Cookie::make((string) config('campaigns.vouchers_cookie'), implode(',', $entries), 60 * 24 * 90, '/r/'.$tenant->slug, null, $request->isSecure(), true, false, 'lax'));
    }

    private function toVoucher(Tenant $tenant, string $publicId, string $token): Response
    {
        return $this->private(redirect()->to(route('customer.voucher', ['restaurant' => $tenant->slug, 'voucher' => $publicId, 't' => $token]), 303));
    }

    private function private(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
