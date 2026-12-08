<?php

namespace App\Http\Controllers\Customer\Concerns;

use App\Http\Middleware\ResolveCustomerSession;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Customer\PortalFormToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Portal forms without a Laravel session (ADR-0019 §2): every POST carries a signed, single-use
 * PortalFormToken bound to an HttpOnly nonce cookie and must come from this site. Shared by the
 * account and loyalty pages; private pages are never cached or indexed.
 */
trait PortalForms
{
    /** @param  array<string, mixed>  $data */
    protected function form(Request $request, Tenant $tenant, string $view, ?Branch $branch, string $locale, array $data, ?string $error, int $status, ?string $field): Response
    {
        $response = $this->view($view, $tenant, $branch, $locale, $data + ['error' => $error, 'errorField' => $field, 'signedIn' => ResolveCustomerSession::customer($request)]);
        $response->setStatusCode($status);

        return $response;
    }

    protected function token(Tenant $tenant, string $purpose): string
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
    protected function refuse(Request $request, Tenant $tenant, string $purpose): ?int
    {
        if (! $this->sameOrigin($request)) {
            return 403;
        }

        return PortalFormToken::consume($request->input('form_token'), $tenant->id, $purpose, $request->cookie((string) config('customers.form_cookie'))) === null ? null : 419;
    }

    protected function cookie(Request $request, Tenant $tenant, string $name, string $value, int $minutes): \Symfony\Component\HttpFoundation\Cookie
    {
        return Cookie::make($name, $value, $minutes, '/r/'.$tenant->slug, null, $request->isSecure(), true, false, 'lax');
    }

    protected function private(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store');
        // same-origin, not no-referrer: under no-referrer browsers send "Origin: null" with the
        // page's own form posts, which the same-origin check must refuse. Other sites (review
        // links, social links) still get no referrer.
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
