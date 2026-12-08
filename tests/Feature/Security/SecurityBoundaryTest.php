<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SecurityBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_are_sent(): void
    {
        $this->get('/')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('X-Request-Id');
    }

    public function test_valid_incoming_request_id_is_propagated_and_invalid_is_replaced(): void
    {
        $this->get('/', ['X-Request-Id' => 'abc12345-trace'])->assertHeader('X-Request-Id', 'abc12345-trace');

        $id = $this->get('/', ['X-Request-Id' => "bad\nvalue"])->headers->get('X-Request-Id');
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $id);
    }

    public function test_customer_routes_are_the_known_read_only_set_and_tenant_routes_require_sign_in(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'customer.'));

        // Phase 07 (ADR-0017): the public portal is sessionless and rate limited. Phase 08
        // (ADR-0018 §8): the offer claim is a POST with its own stricter limiter. Phase 09
        // (ADR-0019 §5): the customer account POSTs, each with its own limiter; every portal
        // route resolves the customer session. Phase 11 (ADR-0021 §1, §9): the category-view
        // beacon and the feedback form, each with its own limiter.
        $posts = [
            'customer.offers.claim' => 'throttle:offer-claim',
            'customer.verify.request' => 'throttle:customer-verify-request',
            'customer.verify.confirm' => 'throttle:customer-verify-confirm',
            'customer.profile' => 'throttle:customer-account',
            'customer.consent' => 'throttle:customer-account',
            'customer.delete' => 'throttle:customer-account',
            'customer.logout' => 'throttle:customer-account',
            'customer.loyalty.join' => 'throttle:loyalty-member',
            'customer.loyalty.claim.store' => 'throttle:loyalty-member',
            'customer.beacon.category' => 'throttle:portal-beacon',
            'customer.feedback.store' => 'throttle:feedback',
        ];
        $this->assertEqualsCanonicalizing(
            ['customer.qr', 'customer.restaurant', 'customer.menus', 'customer.menu', 'customer.item', 'customer.media',
                'customer.offers', 'customer.offers.show', 'customer.offers.claim', 'customer.voucher', 'customer.vouchers',
                'customer.account', 'customer.verify.request', 'customer.verify', 'customer.verify.confirm',
                'customer.profile', 'customer.consent', 'customer.export', 'customer.delete', 'customer.logout',
                'customer.loyalty', 'customer.loyalty.rewards', 'customer.loyalty.account', 'customer.loyalty.join',
                'customer.loyalty.claim.store', 'customer.loyalty.claim',
                'customer.beacon.category', 'customer.feedback', 'customer.feedback.store', 'customer.feedback.thanks'],
            $routes->map->getName()->values()->all(),
        );
        foreach ($routes as $route) {
            $expected = isset($posts[$route->getName()]) ? ['POST'] : ['GET', 'HEAD'];
            $this->assertSame($expected, $route->methods(), $route->getName());
            $middleware = $route->gatherMiddleware();
            $this->assertContains('portal', $middleware, $route->getName());
            $this->assertNotContains('web', $middleware, $route->getName());
            $this->assertTrue(collect($middleware)->contains(fn ($m) => str_starts_with((string) $m, 'throttle:')), $route->getName().' is not rate limited');
            if ($route->getName() !== 'customer.qr') {
                $this->assertContains('customer.session', $middleware, $route->getName());
            }
        }
        foreach ($posts as $name => $limiter) {
            $this->assertContains($limiter, Route::getRoutes()->getByName($name)->gatherMiddleware(), $name);
        }

        $this->get('/app/any-restaurant/dashboard')->assertRedirect(route('login'));
        $this->get('/r/any-restaurant')->assertNotFound();
        $this->get('/q/sometoken')->assertNotFound();
    }

    public function test_every_platform_route_is_behind_platform_middleware(): void
    {
        $platformRoutes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'platform'));

        $this->assertNotEmpty($platformRoutes);
        foreach ($platformRoutes as $route) {
            $middleware = $route->gatherMiddleware();
            foreach (['auth', 'active', 'verified', 'platform'] as $required) {
                $this->assertContains($required, $middleware, $route->uri().' lacks '.$required);
            }
        }
    }

    public function test_every_tenant_route_is_behind_tenant_middleware(): void
    {
        $tenantRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'tenant.'));

        $this->assertNotEmpty($tenantRoutes);

        foreach ($tenantRoutes as $route) {
            $this->assertStringStartsWith('app/{tenant}', $route->uri());
            $middleware = $route->gatherMiddleware();
            foreach (['web', 'auth', 'active', 'verified', 'tenant.resolve', 'tenant.membership'] as $required) {
                $this->assertContains($required, $middleware, $route->uri().' lacks '.$required);
            }
        }
    }

    public function test_state_changing_auth_routes_are_post_only_and_throttled(): void
    {
        foreach (['login.store', 'password.email', 'password.store', 'register.store'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertSame(['POST'], $route->methods());
            $this->assertNotEmpty(array_filter($route->gatherMiddleware(), fn ($m) => str_starts_with($m, 'throttle:')), $name.' not throttled');
        }
    }

    public function test_session_cookie_is_http_only(): void
    {
        $this->assertTrue(config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
    }
}
