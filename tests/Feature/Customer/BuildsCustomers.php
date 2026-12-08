<?php

namespace Tests\Feature\Customer;

use App\DTOs\Tenancy\TenantRegistrationResult;
use App\Enums\Customer\VerificationChannel;
use App\Models\Customer\Customer;
use App\Notifications\Customer\VerificationCodeNotification;
use App\Services\Customer\CustomerVerificationService;
use App\Support\Customer\ContactIdentity;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Campaign\BuildsCampaigns;

/**
 * Shared set-up for the Phase 09 customer tests (ADR-0019). Email codes go through a real
 * mailer setting ("smtp") with Notification::fake(), so nothing is sent and the code is read
 * from the faked notification.
 */
trait BuildsCustomers
{
    use BuildsCampaigns;

    protected function enableEmail(): void
    {
        config(['mail.default' => 'smtp']);
        Notification::fake();
    }

    /** The last code sent by email to this address. */
    protected function lastCode(string $email): string
    {
        $code = null;
        Notification::assertSentOnDemand(VerificationCodeNotification::class, function (VerificationCodeNotification $n, array $channels, object $notifiable) use ($email, &$code): bool {
            if (($notifiable->routes['mail'] ?? null) === $email) {
                $code = $n->code;
            }

            return true;
        });
        $this->assertNotNull($code, 'a code was sent to '.$email);

        return $code;
    }

    /**
     * Test requests keep cookies between calls; this sends exactly the given cookies, as one
     * browser would, so a cookie from an earlier "browser" never leaks into the next request.
     */
    protected function withBrowser(array $cookies): static
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = $cookies;
        // One application serves every test request: drop cookies queued by an earlier one.
        app('cookie')->flushQueuedCookies();

        return $this;
    }

    protected function origin(): array
    {
        return ['Origin' => rtrim((string) config('app.url'), '/')] + $this->phone();
    }

    /** @return array{0: string, 1: string} the form token for $field and the form nonce cookie */
    protected function formFrom(TestResponse $page, string $action): array
    {
        $html = (string) $page->getContent();
        $this->assertSame(1, preg_match('/action="[^"]*'.preg_quote($action, '/').'[^"]*"[^>]*>\s*<input type="hidden" name="form_token" value="([^"]+)"/', $html, $m), 'form '.$action);
        $nonce = collect($page->headers->getCookies())->first(fn ($c) => $c->getName() === config('customers.form_cookie'))?->getValue();

        return [$m[1], (string) $nonce];
    }

    protected function cookieFrom(TestResponse $response, string $name): ?string
    {
        return collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === $name && $c->getValue() !== null && $c->getExpiresTime() > time())?->getValue();
    }

    /** Opens the sign-in page and asks for a code; returns the response and the cookies to carry on. */
    protected function requestCode(string $slug, string $address, array $cookies = [], string $channel = 'email', array $headers = []): array
    {
        $page = $this->withHeaders($this->phone())->withBrowser($cookies)->get(route('customer.account', ['restaurant' => $slug]));
        $page->assertOk();
        [$token, $nonce] = $this->formFrom($page, '/customer/verify/request');
        $cookies[config('customers.form_cookie')] = $nonce;

        $response = $this->withHeaders($headers + $this->origin())->withBrowser($cookies)
            ->post(route('customer.verify.request', ['restaurant' => $slug]), ['form_token' => $token, 'channel' => $channel, 'address' => $address]);
        if (($challenge = $this->cookieFrom($response, (string) config('customers.challenge_cookie'))) !== null) {
            $cookies[config('customers.challenge_cookie')] = $challenge;
        }

        return [$response, $cookies];
    }

    /** Submits the code on the confirmation page; returns the response and the cookies. */
    protected function confirmCode(string $slug, string $code, array $cookies, array $answers = ['privacy' => '1', 'marketing' => '1']): array
    {
        $page = $this->withHeaders($this->phone())->withBrowser($cookies)->get(route('customer.verify', ['restaurant' => $slug]));
        $page->assertOk();
        [$token, $nonce] = $this->formFrom($page, '/customer/verify/confirm');
        $cookies[config('customers.form_cookie')] = $nonce;

        $response = $this->withHeaders($this->origin())->withBrowser($cookies)
            ->post(route('customer.verify.confirm', ['restaurant' => $slug]), ['form_token' => $token, 'code' => $code] + $answers);
        if (($session = $this->cookieFrom($response, (string) config('customers.session.cookie'))) !== null) {
            $cookies[config('customers.session.cookie')] = $session;
        }

        return [$response, $cookies];
    }

    /** The whole sign-in over HTTP; returns the cookies of the signed-in browser. */
    protected function signIn(string $slug, string $email, array $answers = ['privacy' => '1', 'marketing' => '1'], array $cookies = []): array
    {
        [$requested, $cookies] = $this->requestCode($slug, $email, $cookies);
        $requested->assertStatus(303);
        app()->forgetScopedInstances();
        [$confirmed, $cookies] = $this->confirmCode($slug, $this->lastCode(strtolower(trim($email))), $cookies, $answers);
        $confirmed->assertStatus(303);
        $this->assertArrayHasKey(config('customers.session.cookie'), $cookies);
        app()->forgetScopedInstances();

        return $cookies;
    }

    /** A verified customer created through the service (no HTTP). */
    protected function verifiedCustomer(TenantRegistrationResult $r, string $email, bool $marketing = true): Customer
    {
        $this->enableEmail();
        $customer = $this->inTenant($r->tenant, function () use ($r, $email, $marketing): Customer {
            $service = app(CustomerVerificationService::class);
            $issued = $service->request($r->tenant, VerificationChannel::Email, $email, 'en');

            return $service->confirm($r->tenant, $issued->challenge->public_id, $issued->binding, $this->lastCode($email),
                ['privacy' => true, 'marketing' => $marketing])->customer;
        });
        app()->forgetScopedInstances();

        return $customer;
    }

    protected function customerByEmail(TenantRegistrationResult $r, string $email): ?Customer
    {
        return Customer::acrossTenants()->where('tenant_id', $r->tenant->id)
            ->where('email_hash', ContactIdentity::email($email)->hash($r->tenant->id))->first();
    }
}
