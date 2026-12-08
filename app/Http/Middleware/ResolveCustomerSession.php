<?php

namespace App\Http\Middleware;

use App\Models\Customer\Customer;
use App\Models\Tenancy\Tenant;
use App\Services\Customer\CustomerSessionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * SRS §02 ResolveCustomerSession (ADR-0019 §5): on /r/{restaurant} pages, finds the signed-in
 * customer of THIS restaurant from the customer cookie and puts it on the request. A token of
 * another restaurant, an ended, idle or expired session, or a blocked or erased customer
 * resolves to nobody, and a cookie that no longer works is removed. It never trusts anything
 * else the browser says about who it is.
 */
class ResolveCustomerSession
{
    public const ATTRIBUTE = 'mezaplus.customer';

    public function __construct(private readonly CustomerSessionService $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $slug = $request->route('restaurant');
        $cookie = (string) config('customers.session.cookie');
        $token = $request->cookie($cookie);

        if (is_string($slug) && $token !== null) {
            $tenant = preg_match('/^[a-z0-9-]{1,50}$/', $slug) === 1 ? Tenant::query()->where('slug', $slug)->first() : null;
            $customer = $tenant !== null && $tenant->isActive() ? $this->sessions->resolve($tenant, $token) : null;
            if ($customer !== null) {
                $request->attributes->set(self::ATTRIBUTE, $customer);
            } else {
                Cookie::queue(Cookie::forget($cookie, '/r/'.$slug));
            }
        }

        return $next($request);
    }

    public static function customer(Request $request): ?Customer
    {
        $customer = $request->attributes->get(self::ATTRIBUTE);

        return $customer instanceof Customer ? $customer : null;
    }
}
