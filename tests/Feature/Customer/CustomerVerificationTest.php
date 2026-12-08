<?php

namespace Tests\Feature\Customer;

use App\Contracts\Notifications\SmsGateway;
use App\Enums\Customer\ConsentType;
use App\Exceptions\Customer\CustomerRejected;
use App\Models\Customer\Customer;
use App\Models\Customer\CustomerConsent;
use App\Models\Customer\CustomerSession;
use App\Models\Customer\CustomerVerificationChallenge;
use App\Models\Notification\NotificationLog;
use App\Notifications\Customer\VerificationCodeNotification;
use App\Services\Customer\CustomerService;
use App\Services\Customer\CustomerVerificationService;
use App\Services\Notification\Sms\DisabledSmsGateway;
use App\Services\Notification\VerificationCodeSender;
use App\Support\Customer\ContactIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Phase 09 sign-in and registration by one-time code (SRS §06, §09.3, §12; ADR-0019 §1–5). */
class CustomerVerificationTest extends TestCase
{
    use BuildsCustomers, RefreshDatabase;

    public function test_a_customer_registers_with_an_email_code_and_signs_in_again_later(): void
    {
        $live = $this->livePortal('verify-flow');
        $r = $live['r'];
        $this->enableEmail();

        $cookies = $this->signIn('verify-flow', ' Amina@Example.COM ', ['privacy' => '1', 'marketing' => '1', 'name' => 'Amina']);
        $customer = $this->customerByEmail($r, 'amina@example.com');
        $this->assertNotNull($customer);
        $this->assertSame('amina@example.com', $customer->email());
        $this->assertSame('Amina', $customer->name);
        $this->assertNotNull($customer->email_verified_at);
        $this->assertNull($customer->phone_hash);

        // Consents: privacy notice and marketing, with the policy version.
        $consents = CustomerConsent::acrossTenants()->where('customer_id', $customer->id)->get();
        $this->assertEqualsCanonicalizing(['service', 'marketing'], $consents->map(fn ($c) => $c->consent_type->value)->all());
        $this->assertTrue($consents->every(fn ($c) => $c->policy_version === config('customers.policy_version') && $c->revoked_at === null));

        // Nothing sensitive stored in clear.
        $challenge = (array) DB::table('customer_verification_challenges')->first();
        $this->assertNotContains('amina@example.com', $challenge);
        $this->assertStringNotContainsString('amina@example.com', json_encode(DB::table('customers')->first()));
        $this->assertStringNotContainsString('amina@example.com', json_encode(DB::table('notification_logs')->get()));
        $this->assertSame('a•••@example.com', NotificationLog::query()->first()->destination_hint);
        $this->assertSame(1, DB::table('activity_logs')->where('action', 'customer.registered')->where('actor_type', 'customer')->where('actor_id', $customer->id)->count());

        // Signed in: the account page shows the details and a visit code; the cookie is scoped.
        $page = $this->withBrowser($cookies)->get(route('customer.account', ['restaurant' => 'verify-flow']));
        $page->assertOk()->assertSee('Hello, Amina')->assertSee('amina@example.com')->assertSee('Your visit code');
        // Its forms post back here: same-origin keeps the Origin header the form check needs.
        $this->assertSame('same-origin', $page->headers->get('Referrer-Policy'));
        $this->assertSame('no-store, private', $page->headers->get('Cache-Control'));

        // Signing in again (another phone) finds the same customer and starts another session.
        $this->travel(61)->seconds();
        app()->forgetScopedInstances();
        $other = $this->signIn('verify-flow', 'amina@example.com', ['privacy' => '1']);
        $this->assertSame(1, Customer::acrossTenants()->where('tenant_id', $r->tenant->id)->count());
        $this->assertNotSame($cookies[config('customers.session.cookie')], $other[config('customers.session.cookie')]);
        $this->assertSame(2, CustomerSession::acrossTenants()->where('customer_id', $customer->id)->whereNull('revoked_at')->count());
        // Unticked marketing on a later sign-in does not withdraw the earlier choice.
        $this->assertTrue($this->inTenant($r->tenant, fn () => $customer->fresh()->hasActiveConsent(ConsentType::Marketing)));
    }

    public function test_the_session_cookie_is_http_only_scoped_rotated_and_ended_by_sign_out(): void
    {
        $this->livePortal('verify-cookie');
        $this->enableEmail();
        [$requested, $cookies] = $this->requestCode('verify-cookie', 'baraka@example.com');
        $challengeCookie = collect($requested->headers->getCookies())->first(fn ($c) => $c->getName() === config('customers.challenge_cookie'));
        $this->assertTrue($challengeCookie->isHttpOnly());
        $this->assertSame('/r/verify-cookie', $challengeCookie->getPath());
        $this->assertStringStartsWith(route('customer.verify', ['restaurant' => 'verify-cookie']), $requested->headers->get('Location'));

        app()->forgetScopedInstances();
        [$confirmed, $cookies] = $this->confirmCode('verify-cookie', $this->lastCode('baraka@example.com'), $cookies);
        $this->assertStringStartsWith(url('/r/verify-cookie/account'), $confirmed->headers->get('Location'));
        $session = collect($confirmed->headers->getCookies())->first(fn ($c) => $c->getName() === config('customers.session.cookie'));
        $this->assertTrue($session->isHttpOnly());
        $this->assertSame('/r/verify-cookie', $session->getPath());
        $this->assertSame('lax', strtolower((string) $session->getSameSite()));
        $first = $cookies[config('customers.session.cookie')];

        // Verifying again in the same browser rotates the session: the old token stops working.
        $this->travel(61)->seconds();
        app()->forgetScopedInstances();
        $sessionName = config('customers.session.cookie');
        [, $again] = $this->requestCode('verify-cookie', 'baraka@example.com', array_diff_key($cookies, [$sessionName => 1]));
        app()->forgetScopedInstances();
        [$rotated, $cookies] = $this->confirmCode('verify-cookie', $this->lastCode('baraka@example.com'), $again + [$sessionName => $first]);
        $rotated->assertStatus(303);
        app()->forgetScopedInstances();
        $this->assertNotSame($first, $cookies[config('customers.session.cookie')]);
        $this->withBrowser([config('customers.session.cookie') => $first])->get(route('customer.account', ['restaurant' => 'verify-cookie']))->assertSee('Send me a code');

        // Sign out.
        app()->forgetScopedInstances();
        $page = $this->withBrowser($cookies)->get(route('customer.account', ['restaurant' => 'verify-cookie']));
        [$token, $nonce] = $this->formFrom($page, '/customer/logout');
        $this->withHeaders($this->origin())->withBrowser($cookies + [config('customers.form_cookie') => $nonce])
            ->post(route('customer.logout', ['restaurant' => 'verify-cookie']), ['form_token' => $token])->assertStatus(303);
        app()->forgetScopedInstances();
        $this->withBrowser($cookies)->get(route('customer.account', ['restaurant' => 'verify-cookie']))->assertSee('Send me a code');
        $this->assertSame(0, CustomerSession::acrossTenants()->whereNull('revoked_at')->count());
    }

    public function test_answers_never_reveal_whether_an_account_exists_and_blocked_customers_get_no_code(): void
    {
        $live = $this->livePortal('verify-generic');
        $r = $live['r'];
        $customer = $this->verifiedCustomer($r, 'known@example.com');
        Customer::acrossTenants()->whereKey($customer->id)->update(['status' => 'blocked']);
        $this->enableEmail();
        $this->travel(2)->minutes();

        [$known] = $this->requestCode('verify-generic', 'known@example.com');
        app()->forgetScopedInstances();
        [$unknown] = $this->requestCode('verify-generic', 'nobody@example.com');
        $known->assertStatus(303);
        $unknown->assertStatus(303);
        $this->assertSame($known->headers->get('Location'), $unknown->headers->get('Location'));

        // The blocked customer got nothing; the new address got a code; both were logged.
        Notification::assertSentOnDemandTimes(VerificationCodeNotification::class, 1);
        $this->assertSame(['sent', 'skipped', 'sent'], NotificationLog::query()->orderBy('id')->get()->map(fn ($l) => $l->status->value)->all());

        // Bad input is refused without contacting anyone.
        app()->forgetScopedInstances();
        [$bad] = $this->requestCode('verify-generic', 'not-an-email');
        $bad->assertStatus(422)->assertSee('Enter a valid email address.');
    }

    public function test_codes_expire_work_once_and_die_after_five_wrong_tries(): void
    {
        $r = $this->livePortal('verify-otp')['r'];
        $this->enableEmail();

        // Expiry.
        [, $cookies] = $this->requestCode('verify-otp', 'otp@example.com');
        $code = $this->lastCode('otp@example.com');
        $this->travel(11)->minutes();
        app()->forgetScopedInstances();
        [$late] = $this->confirmCode('verify-otp', $code, $cookies);
        $late->assertStatus(422)->assertSee('This code is not valid or has expired.');
        $this->assertSame(0, Customer::acrossTenants()->count());

        // Replay: the same code cannot be used twice.
        $this->travel(2)->minutes();
        Notification::fake();
        app()->forgetScopedInstances();
        [, $cookies] = $this->requestCode('verify-otp', 'otp@example.com');
        $code = $this->lastCode('otp@example.com');
        app()->forgetScopedInstances();
        [$ok, $signedIn] = $this->confirmCode('verify-otp', $code, $cookies);
        $ok->assertStatus(303);
        app()->forgetScopedInstances();
        [$replay] = $this->confirmCode('verify-otp', $code, $cookies);
        $replay->assertStatus(422);

        // Attempts: five wrong codes kill the challenge, even the right code then fails.
        $this->travel(2)->minutes();
        Notification::fake();
        app()->forgetScopedInstances();
        [, $cookies] = $this->requestCode('verify-otp', 'tries@example.com');
        $code = $this->lastCode('tries@example.com');
        $wrong = str_pad((string) (((int) $code + 1) % 1000000), 6, '0', STR_PAD_LEFT);
        for ($i = 0; $i < 5; $i++) {
            app()->forgetScopedInstances();
            $this->confirmCode('verify-otp', $wrong, $cookies)[0]->assertStatus(422);
        }
        $this->assertNotNull(CustomerVerificationChallenge::acrossTenants()->latest('id')->first()->invalidated_at);
        app()->forgetScopedInstances();
        $this->confirmCode('verify-otp', $code, $cookies)[0]->assertStatus(422);
        $this->assertNull($this->customerByEmail($r, 'tries@example.com'));
    }

    public function test_the_code_is_bound_to_the_browser_that_asked_for_it(): void
    {
        $this->livePortal('verify-bind');
        $this->enableEmail();
        [, $cookies] = $this->requestCode('verify-bind', 'bind@example.com');
        $code = $this->lastCode('bind@example.com');

        // Another browser with the same challenge id but another binding secret.
        [$id] = explode('.', $cookies[config('customers.challenge_cookie')]);
        $stolen = [config('customers.challenge_cookie') => $id.'.'.str_repeat('A', 40)];
        app()->forgetScopedInstances();
        $this->confirmCode('verify-bind', $code, $stolen)[0]->assertStatus(422);
        // The right browser still works.
        app()->forgetScopedInstances();
        $this->confirmCode('verify-bind', $code, $cookies)[0]->assertStatus(303);
    }

    public function test_code_requests_are_throttled_per_address_and_per_ip(): void
    {
        $this->livePortal('verify-throttle');
        $this->enableEmail();

        $this->requestCode('verify-throttle', 'slow@example.com')[0]->assertStatus(303);
        app()->forgetScopedInstances();
        $this->requestCode('verify-throttle', 'slow@example.com')[0]->assertStatus(429)->assertSee('Please wait a minute');

        $this->travel(61)->seconds();
        app()->forgetScopedInstances();
        $this->requestCode('verify-throttle', 'slow@example.com')[0]->assertStatus(303);
        $this->travel(61)->seconds();
        app()->forgetScopedInstances();
        $this->requestCode('verify-throttle', 'slow@example.com')[0]->assertStatus(303);
        $this->travel(61)->seconds();
        app()->forgetScopedInstances();
        $this->requestCode('verify-throttle', 'slow@example.com')[0]->assertStatus(429)->assertSee('Too many codes');
        // Only the newest code of an address is open.
        $this->assertSame(1, CustomerVerificationChallenge::acrossTenants()->whereNull('invalidated_at')->count());

        // Per IP: 10 requests an hour whatever the address (5 used above, refusals included).
        for ($i = 0; $i < 5; $i++) {
            app()->forgetScopedInstances();
            $this->requestCode('verify-throttle', "ip{$i}@example.com")[0]->assertStatus(303);
        }
        app()->forgetScopedInstances();
        $this->requestCode('verify-throttle', 'ip-last@example.com')[0]->assertStatus(429);
    }

    public function test_sessions_and_identities_belong_to_one_restaurant(): void
    {
        $a = $this->livePortal('verify-iso-a')['r'];
        $b = $this->livePortal('verify-iso-b', 'Other Place')['r'];
        $this->enableEmail();
        $cookies = $this->signIn('verify-iso-a', 'same@example.com');

        // A's session presented at B is nobody (and the cookie is cleared).
        $page = $this->withBrowser($cookies)->get(route('customer.account', ['restaurant' => 'verify-iso-b']));
        $page->assertOk()->assertSee('Send me a code')->assertDontSee('same@example.com');

        // The same email at B is a separate customer with an unrelated hash.
        app()->forgetScopedInstances();
        $this->signIn('verify-iso-b', 'same@example.com');
        $ca = $this->customerByEmail($a, 'same@example.com');
        $cb = $this->customerByEmail($b, 'same@example.com');
        $this->assertNotSame($ca->id, $cb->id);
        $this->assertNotSame($ca->email_hash, $cb->email_hash);
        $this->assertSame(ContactIdentity::email('same@example.com')->hash($b->tenant->id), $cb->email_hash);

        // A challenge of A cannot be confirmed at B: B's page does not know it, nor does the service.
        app()->forgetScopedInstances();
        [, $cookies] = $this->requestCode('verify-iso-a', 'cross@example.com');
        app()->forgetScopedInstances();
        $this->withHeaders($this->phone())->withBrowser($cookies)->get(route('customer.verify', ['restaurant' => 'verify-iso-b']))
            ->assertRedirect(route('customer.account', ['restaurant' => 'verify-iso-b']));
        [$id, $binding] = explode('.', $cookies[config('customers.challenge_cookie')]);
        $code = $this->lastCode('cross@example.com');
        app()->forgetScopedInstances();
        try {
            $this->inTenant($b->tenant, fn () => app(CustomerVerificationService::class)->confirm($b->tenant, $id, $binding, $code, ['privacy' => true]));
            $this->fail('A challenge of another restaurant was accepted.');
        } catch (CustomerRejected $e) {
            $this->assertSame('invalid_code', $e->reason);
        }
        $this->assertNull($this->customerByEmail($b, 'cross@example.com'));
        // ...and it still works where it was asked for.
        app()->forgetScopedInstances();
        $this->confirmCode('verify-iso-a', $code, $cookies)[0]->assertStatus(303);
        $this->assertNotNull($this->customerByEmail($a, 'cross@example.com'));
    }

    public function test_email_needs_a_real_mailer_and_sms_is_off_until_a_provider_is_approved(): void
    {
        $this->livePortal('verify-channels');
        Notification::fake();

        // The "log" mailer would write the code to a file: refused.
        config(['mail.default' => 'log']);
        $this->withHeaders($this->phone())->get(route('customer.account', ['restaurant' => 'verify-channels']))
            ->assertOk()->assertSee('Signing in is not available at this restaurant yet.')->assertDontSee('Send me a code');
        $this->assertSame([], app(VerificationCodeSender::class)->channels());
        $this->assertInstanceOf(DisabledSmsGateway::class, app(SmsGateway::class));

        // A provider (a test double here) makes the phone channel available; numbers are normalised.
        $sms = new class implements SmsGateway
        {
            public array $sent = [];

            public function name(): string
            {
                return 'test';
            }

            public function available(): bool
            {
                return true;
            }

            public function send(string $to, #[\SensitiveParameter] string $message): void
            {
                $this->sent[] = [$to, $message];
            }
        };
        $this->app->instance(SmsGateway::class, $sms);
        $this->app->forgetInstance(VerificationCodeSender::class);
        app()->forgetScopedInstances();
        [$requested, $cookies] = $this->requestCode('verify-channels', '0712 345 678', channel: 'sms');
        $requested->assertStatus(303);
        $this->assertSame('+255712345678', $sms->sent[0][0]);
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $sms->sent[0][1], $m));
        $this->assertSame('+2557•••••678', NotificationLog::query()->first()->destination_hint);
        app()->forgetScopedInstances();
        $this->confirmCode('verify-channels', $m[1], $cookies)[0]->assertStatus(303);
        $customer = Customer::acrossTenants()->first();
        $this->assertSame('+255712345678', $customer->phone());
        $this->assertNotNull($customer->phone_verified_at);

        // Not a Tanzanian mobile number.
        $this->travel(2)->minutes();
        app()->forgetScopedInstances();
        $this->requestCode('verify-channels', '0212 345 678', channel: 'sms')[0]->assertStatus(422);
        $this->assertCount(1, $sms->sent);
    }

    public function test_blocking_ends_sessions_and_blocked_customers_cannot_sign_in(): void
    {
        $live = $this->livePortal('verify-block');
        $this->enableEmail();
        $cookies = $this->signIn('verify-block', 'blocked@example.com');
        $customer = $this->customerByEmail($live['r'], 'blocked@example.com');

        $this->actingAs($live['r']->owner);
        $this->inTenant($live['r']->tenant, fn () => app(CustomerService::class)->setBlocked($customer, true, $live['r']->owner));
        app()->forgetScopedInstances();
        $this->withBrowser($cookies)->get(route('customer.account', ['restaurant' => 'verify-block']))->assertSee('Send me a code');
        $this->assertSame(0, CustomerSession::acrossTenants()->whereNull('revoked_at')->count());

        // A code request looks the same but sends nothing.
        $this->travel(2)->minutes();
        Notification::fake();
        app()->forgetScopedInstances();
        $this->requestCode('verify-block', 'blocked@example.com')[0]->assertStatus(303);
        Notification::assertNothingSent();
    }

    public function test_forms_need_this_site_and_a_fresh_token(): void
    {
        $this->livePortal('verify-csrf');
        $this->enableEmail();
        $url = route('customer.verify.request', ['restaurant' => 'verify-csrf']);

        $this->withHeaders(['Origin' => 'https://evil.example'] + $this->phone())->post($url, ['address' => 'x@example.com'])->assertForbidden();
        $this->withHeaders($this->phone())->post($url, ['address' => 'x@example.com'])->assertForbidden();
        $this->withHeaders($this->origin())->post($url, ['address' => 'x@example.com', 'form_token' => 'forged'])->assertStatus(419);

        $page = $this->withHeaders($this->phone())->get(route('customer.account', ['restaurant' => 'verify-csrf']));
        [$token, $nonce] = $this->formFrom($page, '/customer/verify/request');
        // A token without its nonce cookie, or used twice.
        $this->withHeaders($this->origin())->post($url, ['address' => 'x@example.com', 'form_token' => $token])->assertStatus(419);
        app()->forgetScopedInstances();
        $this->withHeaders($this->origin())->withBrowser([config('customers.form_cookie') => $nonce])
            ->post($url, ['address' => 'x@example.com', 'form_token' => $token, 'channel' => 'email'])->assertStatus(303);
        app()->forgetScopedInstances();
        $this->withHeaders($this->origin())->withBrowser([config('customers.form_cookie') => $nonce])
            ->post($url, ['address' => 'y@example.com', 'form_token' => $token, 'channel' => 'email'])->assertStatus(419);
        Notification::assertSentOnDemandTimes(VerificationCodeNotification::class, 1);
    }
}
