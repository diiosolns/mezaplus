<?php

namespace App\Providers;

use App\Enums\Access\PermissionScope;
use App\Http\Middleware\EnsureTenantActive;
use App\Http\Middleware\EnsureTenantMembership;
use App\Http\Middleware\ResolveTenant;
use App\Models\User;
use App\Services\Access\PlatformAccessService;
use App\Services\Access\TenantAccessService;
use App\Support\Access\PermissionCatalog;
use App\Support\TenantContext;
use App\Support\ThemeResolver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One tenant context per request / per job (scoped instances are flushed by the
        // queue worker between jobs; we also clear explicitly below).
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        Paginator::useBootstrapFive();

        $this->configurePasswords();
        $this->configureRateLimiting();
        $this->configureGates();
        $this->configureTenancy();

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
        RateLimiter::for('registration', fn (Request $request) => Limit::perHour(10)->by((string) $request->ip()));
        RateLimiter::for('preferences', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->id ?: (string) $request->ip()));
    }

    /**
     * Gate abilities are permission codes (module.action, SRS §08). One before-hook routes
     * each catalogue code to its own scope's service, so a platform role can never satisfy
     * a tenant ability and vice versa. Catalogue codes are decided here (allow or deny);
     * other abilities fall through to policies and explicit gates.
     */
    private function configureGates(): void
    {
        Gate::before(function (User $user, string $ability): ?bool {
            return match (PermissionCatalog::scopeOf($ability)) {
                PermissionScope::Platform => $this->app->make(PlatformAccessService::class)->can($user, $ability),
                PermissionScope::Tenant => $this->app->make(TenantAccessService::class)->can($user, $ability),
                null => null,
            };
        });
    }

    private function configureTenancy(): void
    {
        // Long-lived queue workers: never let one job's tenant context reach the next.
        // Sync jobs run inline inside the caller's unit of work; WithTenantContext restores
        // the caller's context for them, so they are left alone here.
        $clear = function (JobProcessing|JobProcessed|JobExceptionOccurred $event): void {
            if ($event->connectionName !== 'sync') {
                $this->app->make(TenantContext::class)->clear();
            }
        };
        Event::listen(JobProcessing::class, $clear);
        Event::listen(JobProcessed::class, $clear);
        Event::listen(JobExceptionOccurred::class, $clear);

        // Livewire update requests re-run the original route's tenant middleware.
        Livewire::addPersistentMiddleware([
            ResolveTenant::class,
            EnsureTenantMembership::class,
            EnsureTenantActive::class,
        ]);
    }
}
