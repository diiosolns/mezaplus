<?php

namespace App\Http\Middleware;

use App\Services\Access\TwoFactorService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform users must use two-step sign-in (ADR-0022 §1). Without it they are sent to
 * Account → Security to set it up; nothing on /platform opens until they have.
 */
class EnsureTwoFactorEnrolled
{
    public function __construct(private readonly TwoFactorService $twoFactor) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user !== null && $this->twoFactor->required($user) && ! $this->twoFactor->enabled($user)) {
            return redirect()->route('account.security')
                ->with('error', __('Set up two-step sign-in to use the platform administration.'));
        }

        return $next($request);
    }
}
