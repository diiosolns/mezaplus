<?php

namespace App\Providers;

use App\Models\User;
use App\Support\PlatformAccess;
use App\Support\ThemeResolver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        $this->configurePasswords();
        $this->configureRateLimiting();
        $this->configureGates();

        View::composer(['layouts.*', 'errors.*'], function (\Illuminate\View\View $view): void {
            $preference = ThemeResolver::preference(request());
            $view->with('themePreference', $preference);
            $view->with('themeAttribute', ThemeResolver::initialAttribute($preference));
        });
    }

    private function configurePasswords(): void
    {
        Password::defaults(function (): Password {
            $rule = Password::min(10)->letters()->numbers()->max(255);

            return config('mezaplus.passwords.check_compromised') ? $rule->uncompromised() : $rule;
        });
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by((string) $request->ip()));
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(5)->by((string) $request->ip()));
        RateLimiter::for('preferences', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->id ?: (string) $request->ip()));
    }

    /**
     * Gate naming follows the module.action permission convention (SRS §08).
     * Phase 03 re-implements these on top of platform roles/permissions.
     */
    private function configureGates(): void
    {
        Gate::define('platform.access', fn (User $user): bool => PlatformAccess::isPlatformOwner($user));
        Gate::define('platform.settings.manage', fn (User $user): bool => PlatformAccess::isPlatformOwner($user));
    }
}
