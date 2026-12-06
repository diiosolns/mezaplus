<?php

namespace App\Http\Controllers\Preferences;

use App\Enums\ThemePreference;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Persists light/dark/auto. Guests: a one-year cookie. Signed-in users: also their profile,
 * so the choice follows them to other devices.
 */
class ThemeController extends Controller
{
    public const COOKIE = 'mezaplus_theme';

    public function update(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'theme' => ['required', 'string', Rule::enum(ThemePreference::class)],
        ]);

        $request->user()?->forceFill(['theme' => $validated['theme']])->save();

        $cookie = cookie(self::COOKIE, $validated['theme'], 60 * 24 * 365, httpOnly: true, sameSite: 'lax');

        if ($request->expectsJson()) {
            return response()->json(['theme' => $validated['theme']])->withCookie($cookie);
        }

        return back(fallback: route('home'))->withCookie($cookie);
    }
}
