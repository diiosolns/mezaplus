<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on every response, including the Content-Security-Policy (SRS §12 web
 * security, ADR-0022 §4).
 *
 * - A nonce is created per request before the page renders; Vite, Livewire and the few inline
 *   scripts use it. Injected inline scripts and on* attributes are refused.
 * - The customer portal (/q, /r) runs no Alpine or Livewire, so it gets no 'unsafe-eval'.
 * - Staff, platform and marketing pages use Livewire/Alpine, which evaluate expressions:
 *   'unsafe-eval' is allowed there. Staff and platform pages send the policy as enforced or
 *   report-only according to mezaplus.security.csp_staff_mode.
 * - A policy set by the controller (media files, QR previews: sandbox) is kept.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        if (! $headers->has('Referrer-Policy')) {
            // A stricter policy set by the controller (e.g. token pages) is kept.
            $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if (config('mezaplus.security.hsts') && $request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if (config('mezaplus.security.csp') && ! $headers->has('Content-Security-Policy')) {
            $area = $this->area($request);
            $header = $area === 'staff' && config('mezaplus.security.csp_staff_mode') === 'report'
                ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';
            $headers->set($header, $this->policy($nonce, $area !== 'portal'));
        }

        return $response;
    }

    /** portal: /q and /r; staff: /app, /platform, /account, /livewire; marketing: the rest. */
    private function area(Request $request): string
    {
        $first = explode('/', trim($request->path(), '/'))[0] ?? '';

        return match (true) {
            in_array($first, ['q', 'r'], true) => 'portal',
            in_array($first, ['app', 'platform', 'account', 'livewire'], true) => 'staff',
            default => 'marketing',
        };
    }

    public function policy(string $nonce, bool $allowEval): string
    {
        $dev = is_file(public_path('hot')) ? ' '.trim((string) @file_get_contents(public_path('hot'))) : '';
        $devWs = $dev !== '' ? ' '.preg_replace('#^http#', 'ws', trim($dev)) : '';
        $script = "'self' 'nonce-{$nonce}'".($allowEval ? " 'unsafe-eval'" : '').$dev;

        return implode('; ', [
            "default-src 'self'",
            "script-src {$script}",
            // Inline style attributes are used throughout the Tabler markup and the branding
            // preview; styles cannot run code, so 'unsafe-inline' is kept for styles only.
            "style-src 'self' 'unsafe-inline'{$dev}",
            "img-src 'self' data: blob:",
            "font-src 'self' data:{$dev}",
            "connect-src 'self'{$dev}{$devWs}",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            'report-uri '.route('csp-report', absolute: false),
        ]);
    }
}
