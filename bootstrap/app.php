<?php

use App\Http\Middleware\EnsureBranchAccess;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsurePlatformUser;
use App\Http\Middleware\EnsureSubscriptionActive;
use App\Http\Middleware\EnsureTenantActive;
use App\Http\Middleware\EnsureTenantMembership;
use App\Http\Middleware\EnsureTwoFactorEnrolled;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ResolveCustomerSession;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TrackRequestContext;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware(['web', 'auth', 'active', 'verified', 'platform', 'two-factor'])
                ->prefix('platform')
                ->name('platform.')
                ->group(base_path('routes/platform.php'));

            Route::middleware(['web', 'auth', 'active', 'verified', 'tenant.resolve', 'tenant.membership'])
                ->prefix('app/{tenant}')
                ->name('tenant.')
                ->group(base_path('routes/tenant.php'));
            Route::middleware('portal')->group(base_path('routes/customer.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(TrackRequestContext::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->web(append: [SetLocale::class]);
        // Public customer portal (ADR-0017 §10): no session or CSRF; cookies are plain
        // (random visitor id, language code) and validated on read.
        $middleware->group('portal', [
            AddQueuedCookiesToResponse::class,
            SubstituteBindings::class,
        ]);

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'platform' => EnsurePlatformUser::class,
            'two-factor' => EnsureTwoFactorEnrolled::class,
            'tenant.resolve' => ResolveTenant::class,
            'tenant.membership' => EnsureTenantMembership::class,
            'tenant.active' => EnsureTenantActive::class,
            'tenant.permission' => EnsurePermission::class,
            'tenant.branch' => EnsureBranchAccess::class,
            'customer.session' => ResolveCustomerSession::class,
            'subscription.active' => EnsureSubscriptionActive::class,
            'feature' => EnsureFeatureEnabled::class,
        ]);

        // Tenant context must exist before route model binding so child models resolve
        // inside the tenant's scope.
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveTenant::class);
        // Branch checks need the route's branch already resolved (inside the tenant scope).
        $middleware->appendToPriorityList(SubstituteBindings::class, EnsureBranchAccess::class);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('account.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation']);
    })->create();
