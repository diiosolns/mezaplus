<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * SRS §02 TrackRequestContext: attaches a request id to logs and queued jobs
 * (Laravel Context propagates to jobs) and returns it as X-Request-Id.
 *
 * Also starts every request with an empty tenant context, so tenant context can only come
 * from this request's own resolution (never left over from a previous request in a
 * long-lived process).
 */
class TrackRequestContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $incoming = (string) $request->headers->get('X-Request-Id', '');
        $requestId = preg_match('/^[A-Za-z0-9-]{8,64}$/', $incoming) === 1 ? $incoming : (string) Str::uuid();

        Context::add('request_id', $requestId);
        app(TenantContext::class)->clear();

        $response = $next($request);
        $response->headers->set('X-Request-Id', $requestId);

        return $response;
    }
}
