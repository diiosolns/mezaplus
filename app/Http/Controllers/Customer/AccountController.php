<?php

namespace App\Http\Controllers\Customer;

use App\Enums\Campaign\CouponStatus;
use App\Enums\Customer\ConsentType;
use App\Enums\Customer\VerificationChannel;
use App\Exceptions\Customer\CustomerRejected;
use App\Http\Middleware\ResolveCustomerSession;
use App\Models\Campaign\Coupon;
use App\Models\Customer\Customer;
use App\Models\Customer\CustomerConsent;
use App\Models\Customer\CustomerVerificationChallenge;
use App\Models\Customer\CustomerVisit;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Customer\CustomerPrivacyService;
use App\Services\Customer\CustomerService;
use App\Services\Customer\CustomerSessionService;
use App\Services\Customer\CustomerVerificationService;
use App\Services\Customer\PortalFormToken;
use App\Services\Qr\PublicPortal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Customer accounts on the portal (SRS §06, §09.3, ADR-0019 §2–8, §11):
 *
 * - GET  /r/{restaurant}/account: sign in (phone or email) or, when signed in, the profile:
 *   name, birthday, personal-offer consent, visit code, recent visits, data download,
 *   account deletion, sign out.
 * - POST /r/{restaurant}/customer/verify/request, GET /customer/verify,
 *   POST /customer/verify/confirm: the one-time code (SRS routes). The pending challenge is
 *   bound to this browser by an HttpOnly cookie; answers never say whether an account exists.
 * - POST /customer/profile, /customer/consent, /customer/delete, /customer/logout and
 *   GET /customer/export (signed-in customer only).
 *
 * Every POST carries a signed single-use form token bound to a nonce cookie and must come with
 * a same-site Origin or Referer (the portal has no session or CSRF middleware). Account pages
 * stay reachable while a restricted subscription hides the menu (privacy rights); new sign-ins
 * do not. Pages are never cached or indexed.
 */
class AccountController extends PortalController
{
    private const RETURN_PATTERN = '/^(offers(\/[0-9A-Z]{26})?|vouchers|account)$/';

    public function show(Request $request, string $restaurant): Response
    {
        return $this->private($this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($request): Response {
            $customer = ResolveCustomerSession::customer($request);

            return $customer !== null
                ? $this->profilePage($request, $tenant, $branch, $locale, $customer)
                : $this->signInPage($request, $tenant, $branch, $locale);
        }, whileHidden: true));
    }

    public function requestCode(Request $request, string $restaurant): Response
    {
        return $this->private($this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($request): Response {
            if (($refused = $this->refuse($request, $tenant, 'verify-request')) !== null) {
                return $refused === 419 ? $this->signInPage($request, $tenant, $branch, $locale, __('This page was open too long or was already used. Please try again.'), 419) : $this->unavailable($refused, $tenant);
            }

            $channel = VerificationChannel::tryFrom((string) $request->input('channel')) ?? VerificationChannel::Email;
            try {
                $issued = app(CustomerVerificationService::class)->request($tenant, $channel, $request->input('address'), $locale);
            } catch (CustomerRejected $e) {
                return $this->signInPage($request, $tenant, $branch, $locale, $e->getMessage(), $e->reason === 'throttled' ? 429 : 422, $e->field);
            }

            Cookie::queue($this->cookie($request, $tenant, (string) config('customers.challenge_cookie'),
                $issued->challenge->public_id.'.'.$issued->binding, (int) config('customers.verification.code_minutes', 10) + 5));

            return redirect()->to(route('customer.verify', ['restaurant' => $tenant->slug] + $this->returnQuery($request) + PublicPortal::query($branch)), 303);
        }));
    }

    public function verify(Request $request, string $restaurant): Response
    {
        return $this->private($this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($request): Response {
            return $this->confirmPage($request, $tenant, $branch, $locale);
        }));
    }

    public function confirm(Request $request, string $restaurant): Response
    {
        return $this->private($this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($request): Response {
            if (($refused = $this->refuse($request, $tenant, 'verify-confirm')) !== null) {
                return $refused === 419 ? $this->confirmPage($request, $tenant, $branch, $locale, __('This page was open too long or was already used. Please try again.'), 419) : $this->unavailable($refused, $tenant);
            }

            [$challengeId, $binding] = $this->pendingChallenge($request);
            try {
                $verified = app(CustomerVerificationService::class)->confirm($tenant, $challengeId, $binding, $request->input('code'), [
                    'privacy' => $request->boolean('privacy'),
                    'marketing' => $request->boolean('marketing'),
                    'name' => $request->input('name'),
                ]);
            } catch (CustomerRejected $e) {
                return $this->confirmPage($request, $tenant, $branch, $locale, $e->getMessage(), 422, $e->field);
            }

            $cookie = (string) config('customers.session.cookie');
            $token = app(CustomerSessionService::class)->start($tenant, $verified->customer, $request->cookie($cookie));
            app(CustomerService::class)->linkVisitor($verified->customer, $this->tracking->currentVisitorId($tenant, $request));

            Cookie::queue($this->cookie($request, $tenant, $cookie, $token, (int) config('customers.session.absolute_days', 90) * 24 * 60));
            Cookie::queue(Cookie::forget((string) config('customers.challenge_cookie'), '/r/'.$tenant->slug));

            return redirect()->to($this->returnUrl($request, $tenant, $branch), 303);
        }));
    }

    public function updateProfile(Request $request, string $restaurant): Response
    {
        return $this->signedIn($request, $restaurant, 'profile', function (Tenant $tenant, ?Branch $branch, string $locale, Customer $customer) use ($request): Response {
            try {
                app(CustomerService::class)->updateProfile($customer, $request->only(['name', 'birth_month', 'birth_day']));
            } catch (CustomerRejected $e) {
                return $this->profilePage($request, $tenant, $branch, $locale, $customer, $e->getMessage(), 422, $e->field);
            }

            return $this->toAccount($tenant, 'saved');
        });
    }

    public function consent(Request $request, string $restaurant): Response
    {
        return $this->signedIn($request, $restaurant, 'consent', function (Tenant $tenant, ?Branch $branch, string $locale, Customer $customer) use ($request): Response {
            app(CustomerService::class)->setMarketingConsent($customer, $request->boolean('marketing'));

            return $this->toAccount($tenant, $request->boolean('marketing') ? 'consent_on' : 'consent_off');
        });
    }

    public function export(Request $request, string $restaurant): Response
    {
        return $this->private($this->page($request, $restaurant, function (Tenant $tenant) use ($request): Response {
            $customer = ResolveCustomerSession::customer($request);
            if ($customer === null) {
                return redirect()->to(route('customer.account', ['restaurant' => $tenant->slug]), 303);
            }

            $data = app(CustomerPrivacyService::class)->export($customer);

            return response()->json($data, 200, [
                'Content-Disposition' => 'attachment; filename="'.$tenant->slug.'-my-data.json"',
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }, whileHidden: true));
    }

    public function destroy(Request $request, string $restaurant): Response
    {
        return $this->signedIn($request, $restaurant, 'delete', function (Tenant $tenant, ?Branch $branch, string $locale, Customer $customer) use ($request): Response {
            if (! $request->boolean('confirm')) {
                return $this->profilePage($request, $tenant, $branch, $locale, $customer, __('Tick the box to confirm that you want to delete your account.'), 422, 'confirm');
            }

            app(CustomerPrivacyService::class)->erase($customer, CustomerPrivacyService::BY_CUSTOMER);
            Cookie::queue(Cookie::forget((string) config('customers.session.cookie'), '/r/'.$tenant->slug));

            return $this->toAccount($tenant, 'deleted');
        });
    }

    public function logout(Request $request, string $restaurant): Response
    {
        return $this->private($this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($request): Response {
            if (($refused = $this->refuse($request, $tenant, 'logout')) !== null) {
                return $refused === 419 ? $this->toAccount($tenant) : $this->unavailable($refused, $tenant);
            }

            $cookie = (string) config('customers.session.cookie');
            app(CustomerSessionService::class)->end($tenant, $request->cookie($cookie));
            Cookie::queue(Cookie::forget($cookie, '/r/'.$tenant->slug));

            return $this->toAccount($tenant, 'signed_out');
        }, whileHidden: true));
    }

    /**
     * @param  \Closure(Tenant, ?Branch, string, Customer): Response  $action
     */
    private function signedIn(Request $request, string $restaurant, string $purpose, \Closure $action): Response
    {
        return $this->private($this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($request, $purpose, $action): Response {
            $customer = ResolveCustomerSession::customer($request);
            if ($customer === null) {
                return $this->toAccount($tenant);
            }
            if (($refused = $this->refuse($request, $tenant, $purpose)) !== null) {
                return $refused === 419
                    ? $this->profilePage($request, $tenant, $branch, $locale, $customer, __('This page was open too long or was already used. Please try again.'), 419)
                    : $this->unavailable($refused, $tenant);
            }

            return $action($tenant, $branch, $locale, $customer);
        }, whileHidden: true));
    }

    private function signInPage(Request $request, Tenant $tenant, ?Branch $branch, string $locale, ?string $error = null, int $status = 200, ?string $field = null): Response
    {
        $channels = app(CustomerVerificationService::class)->channels();
        $requested = VerificationChannel::tryFrom((string) ($request->input('channel') ?? $request->query('channel')));

        return $this->form($request, $tenant, 'customer.account-sign-in', $branch, $locale, [
            'channels' => $channels,
            'channel' => in_array($requested, $channels, true) ? $requested : ($channels[0] ?? null),
            'address' => $status !== 200 ? mb_substr((string) $request->input('address'), 0, 254) : '',
            'requestToken' => $this->token($tenant, 'verify-request'),
            'returnTo' => $this->returnQuery($request),
            'notice' => $this->notice($request),
            'menuVisible' => $this->portal->visible($tenant),
        ], $error, $status, $field);
    }

    private function confirmPage(Request $request, Tenant $tenant, ?Branch $branch, string $locale, ?string $error = null, int $status = 200, ?string $field = null): Response
    {
        [$challengeId] = $this->pendingChallenge($request);
        $challenge = $challengeId !== null ? CustomerVerificationChallenge::query()->where('public_id', $challengeId)->first() : null;
        if ($challenge === null) {
            return redirect()->to(route('customer.account', ['restaurant' => $tenant->slug] + $this->returnQuery($request)), 303);
        }

        return $this->form($request, $tenant, 'customer.account-verify', $branch, $locale, [
            'hint' => $challenge->destination_hint,
            'channel' => $challenge->channel,
            'minutes' => (int) config('customers.verification.code_minutes', 10),
            'confirmToken' => $this->token($tenant, 'verify-confirm'),
            'requestToken' => $this->token($tenant, 'verify-request'),
            'returnTo' => $this->returnQuery($request),
            'name' => mb_substr((string) $request->input('name'), 0, 80),
            'marketing' => $request->boolean('marketing'),
        ], $error, $status, $field);
    }

    private function profilePage(Request $request, Tenant $tenant, ?Branch $branch, string $locale, Customer $customer, ?string $error = null, int $status = 200, ?string $field = null): Response
    {
        $customer->refresh();
        $marketing = CustomerConsent::query()->where('customer_id', $customer->id)->where('consent_type', ConsentType::Marketing->value)->whereNull('revoked_at')->first();

        return $this->form($request, $tenant, 'customer.account', $branch, $locale, [
            'customer' => $customer,
            'marketing' => $marketing,
            'visitCode' => app(CustomerService::class)->visitCode($customer),
            'visitMinutes' => (int) config('customers.visit_code.minutes', 10),
            'visits' => CustomerVisit::query()->where('customer_id', $customer->id)->with('branch')->latest('visited_at')->limit(10)->get(),
            'vouchers' => Coupon::query()->where('customer_id', $customer->id)->where('status', CouponStatus::Claimed->value)
                ->where('expires_at', '>', now())->with('campaign')->latest('claimed_at')->limit(10)->get(),
            'tokens' => [
                'profile' => $this->token($tenant, 'profile'),
                'consent' => $this->token($tenant, 'consent'),
                'delete' => $this->token($tenant, 'delete'),
                'logout' => $this->token($tenant, 'logout'),
            ],
            'notice' => $this->notice($request),
            'months' => collect(range(1, 12))->mapWithKeys(fn (int $m): array => [$m => now()->setDate(2024, $m, 1)->locale($locale)->translatedFormat('F')])->all(),
            'oldName' => $status !== 200 ? mb_substr((string) $request->input('name'), 0, 80) : $customer->name,
        ], $error, $status, $field);
    }

    /** @param  array<string, mixed>  $data */
    private function form(Request $request, Tenant $tenant, string $view, ?Branch $branch, string $locale, array $data, ?string $error, int $status, ?string $field): Response
    {
        $response = $this->view($view, $tenant, $branch, $locale, $data + ['error' => $error, 'errorField' => $field, 'signedIn' => ResolveCustomerSession::customer($request)]);
        $response->setStatusCode($status);

        return $response;
    }

    private function token(Tenant $tenant, string $purpose): string
    {
        $request = request();
        $name = (string) config('customers.form_cookie');
        $nonce = $request->attributes->get('mezaplus.form_nonce') ?? $request->cookie($name);
        if (! PortalFormToken::isWellFormedNonce($nonce)) {
            $nonce = PortalFormToken::nonce();
        }
        $request->attributes->set('mezaplus.form_nonce', $nonce);
        Cookie::queue($this->cookie($request, $tenant, $name, (string) $nonce, 60));

        return PortalFormToken::issue($tenant->id, $purpose, (string) $nonce);
    }

    /** null when the POST may go ahead, else the status: 403 (another site) or 419 (token). */
    private function refuse(Request $request, Tenant $tenant, string $purpose): ?int
    {
        if (! $this->sameOrigin($request)) {
            return 403;
        }

        return PortalFormToken::consume($request->input('form_token'), $tenant->id, $purpose, $request->cookie((string) config('customers.form_cookie'))) === null ? null : 419;
    }

    /** @return array{0: ?string, 1: ?string} challenge public id and binding secret from the cookie */
    private function pendingChallenge(Request $request): array
    {
        $raw = $request->cookie((string) config('customers.challenge_cookie'));
        if (is_string($raw) && preg_match('/^([0-9A-Z]{26})\.([A-Za-z0-9]{40})$/', $raw, $m) === 1) {
            return [$m[1], $m[2]];
        }

        return [null, null];
    }

    /** @return array<string, string> */
    private function returnQuery(Request $request): array
    {
        $return = $request->input('return', $request->query('return'));

        return is_string($return) && preg_match(self::RETURN_PATTERN, $return) === 1 ? ['return' => $return] : [];
    }

    private function returnUrl(Request $request, Tenant $tenant, ?Branch $branch): string
    {
        $return = $this->returnQuery($request)['return'] ?? 'account';
        $url = url('/r/'.$tenant->slug.'/'.$return);
        $query = http_build_query(PublicPortal::query($branch));

        return $query !== '' ? $url.'?'.$query : $url;
    }

    private function notice(Request $request): ?string
    {
        return match ($request->query('done')) {
            'saved' => __('Your details are saved.'),
            'consent_on' => __('Personal offers are on. You can turn them off at any time.'),
            'consent_off' => __('Personal offers are off. Your account and vouchers are not affected.'),
            'deleted' => __('Your account has been deleted. Vouchers you claimed while signed in can no longer be shown here.'),
            'signed_out' => __('You are signed out.'),
            default => null,
        };
    }

    private function toAccount(Tenant $tenant, ?string $done = null): Response
    {
        return redirect()->to(route('customer.account', ['restaurant' => $tenant->slug] + ($done !== null ? ['done' => $done] : []) + PublicPortal::query($this->portal->branch(request(), $tenant))), 303);
    }

    private function cookie(Request $request, Tenant $tenant, string $name, string $value, int $minutes): \Symfony\Component\HttpFoundation\Cookie
    {
        return Cookie::make($name, $value, $minutes, '/r/'.$tenant->slug, null, $request->isSecure(), true, false, 'lax');
    }

    private function private(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
