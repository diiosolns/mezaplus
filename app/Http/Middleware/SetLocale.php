<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the UI language (SRS §02 SetLocale): session choice, then the signed-in
 * user's saved preference, then the browser's Accept-Language, then APP_LOCALE.
 */
class SetLocale
{
    public const SESSION_KEY = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->resolve($request);

        app()->setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }

    private function resolve(Request $request): string
    {
        if ($request->hasSession() && Locales::isSupported($fromSession = $request->session()->get(self::SESSION_KEY))) {
            return $fromSession;
        }

        if (Locales::isSupported($fromUser = $request->user()?->locale)) {
            return $fromUser;
        }

        $preferred = $request->getPreferredLanguage(Locales::codes());

        if (Locales::isSupported($preferred) && $request->headers->has('Accept-Language')) {
            return $preferred;
        }

        return Locales::isSupported(config('app.locale')) ? config('app.locale') : 'en';
    }
}
