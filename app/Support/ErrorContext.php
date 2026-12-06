<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/**
 * Chooses a safe "return" link for error pages from the request path only.
 * Never echoes a Referer or other user-controlled URL, and never queries the
 * database (500/503 pages must render while the database is unavailable).
 */
final class ErrorContext
{
    /**
     * @return array{area: string, url: string, label: string}
     */
    public static function for(?Request $request, int $status = 404): array
    {
        $path = $request?->path() ?? '/';
        $hasUser = self::hasUser($status);

        if (str_starts_with($path, 'platform') && $hasUser && Route::has('platform.dashboard')) {
            return ['area' => 'platform', 'url' => route('platform.dashboard'), 'label' => __('Back to platform dashboard')];
        }

        if (preg_match('#^r/([a-z0-9][a-z0-9-]{0,62})(?:/|$)#', $path, $m) === 1) {
            return ['area' => 'customer', 'url' => url('r/'.$m[1]), 'label' => __('Back to restaurant')];
        }

        if ((str_starts_with($path, 'app') || str_starts_with($path, 'account')) && $hasUser && Route::has('account.dashboard')) {
            return ['area' => 'tenant', 'url' => route('account.dashboard'), 'label' => __('Back to dashboard')];
        }

        if ($hasUser && Route::has('account.dashboard')) {
            return ['area' => 'marketing', 'url' => route('account.dashboard'), 'label' => __('Back to dashboard')];
        }

        return ['area' => 'marketing', 'url' => Route::has('home') ? route('home') : url('/'), 'label' => __('Back to home')];
    }

    private static function hasUser(int $status): bool
    {
        try {
            // Server errors may be caused by the database: only use an already-resolved user.
            return $status >= 500 ? Auth::hasUser() : Auth::check();
        } catch (\Throwable) {
            return false;
        }
    }
}
