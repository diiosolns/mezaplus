<?php

namespace App\Support;

use App\Enums\ThemePreference;
use App\Http\Controllers\Preferences\ThemeController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class ThemeResolver
{
    /** Signed-in user's saved theme, else the theme cookie, else auto. */
    public static function preference(?Request $request): string
    {
        try {
            $fromUser = Auth::hasUser() ? Auth::user()?->theme : null;
        } catch (\Throwable) {
            $fromUser = null;
        }

        if ($fromUser instanceof ThemePreference) {
            return $fromUser->value;
        }

        $fromCookie = $request?->cookie(ThemeController::COOKIE);

        return is_string($fromCookie) && ThemePreference::tryFrom($fromCookie) !== null ? $fromCookie : ThemePreference::Auto->value;
    }

    /** Value for the html data-bs-theme attribute before JavaScript runs. */
    public static function initialAttribute(string $preference): string
    {
        return $preference === 'dark' ? 'dark' : 'light';
    }
}
