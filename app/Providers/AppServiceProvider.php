<?php

namespace App\Providers;

use App\Contracts\Notifications\SmsGateway;
use App\DTOs\Restaurant\ReadinessItem;
use App\Enums\Access\PermissionScope;
use App\Enums\Menu\MenuItemStatus;
use App\Http\Middleware\EnsureBranchAccess;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsurePlatformUser;
use App\Http\Middleware\EnsureSubscriptionActive;
use App\Http\Middleware\EnsureTenantActive;
use App\Http\Middleware\EnsureTenantMembership;
use App\Http\Middleware\EnsureTwoFactorEnrolled;
use App\Http\Middleware\ResolveTenant;
use App\Livewire\Tenant\Qr\QRCodeGenerator;
use App\Models\Access\Role;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Billing\TenantSubscription;
use App\Models\Campaign\Campaign;
use App\Models\Customer\Customer;
use App\Models\Loyalty\LoyaltyProgram;
use App\Models\Menu\Menu;
use App\Models\Menu\MenuItem;
use App\Models\Qr\QrCode;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\EmployeeInvitation;
use App\Models\Tenancy\TenantMembership;
use App\Models\User;
use App\Policies\BranchPolicy;
use App\Policies\CampaignPolicy;
use App\Policies\CustomerPolicy;
use App\Policies\EmployeeInvitationPolicy;
use App\Policies\LoyaltyProgramPolicy;
use App\Policies\MenuItemPolicy;
use App\Policies\MenuPolicy;
use App\Policies\QrCodePolicy;
use App\Policies\RolePolicy;
use App\Policies\TenantMembershipPolicy;
use App\Policies\UserPolicy;
use App\Services\Access\PlatformAccessService;
use App\Services\Access\TenantAccessService;
use App\Services\Billing\FeatureAccessService;
use App\Services\Notification\Sms\DisabledSmsGateway;
use App\Services\Platform\ScheduledTaskMonitor;
use App\Services\Restaurant\PublishReadinessService;
use App\Support\Access\PermissionCatalog;
use App\Support\TenantContext;
use App\Support\ThemeResolver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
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
        // SMS provider (ADR-0019 §1): only the disabled driver exists until a provider is approved.
        $this->app->singleton(SmsGateway::class, fn () => match ((string) config('customers.channels.sms.driver', 'none')) {
            default => new DisabledSmsGateway,
        });
        // Plan features are cached per request/job only (limits can change at any time).
        $this->app->scoped(FeatureAccessService::class);
        // Later modules add readiness checks per request (Phase 06 menu items).
        $this->app->scoped(PublishReadinessService::class);
        $this->app->afterResolving(PublishReadinessService::class, function (PublishReadinessService $readiness): void {
            $readiness->extend(function (): ReadinessItem {
                $tenant = app(TenantContext::class)->tenantOrFail('check menu items');

                return new ReadinessItem('menu_items', __('Menu has items'),
                    MenuItem::query()->where('status', MenuItemStatus::Active->value)->exists(), true,
                    null, route('tenant.menus.index', $tenant));
            });
        });
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        Paginator::useBootstrapFive();

        // Behind a host's proxy or load balancer (ADR-0022 §4): trust its X-Forwarded-* headers
        // only for the configured addresses, so HTTPS, client IPs and rate limits are right.
        $proxies = trim((string) config('mezaplus.security.trusted_proxies'));
        if ($proxies !== '') {
            TrustProxies::at($proxies === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $proxies)))));
        }

        $this->configurePasswords();
        $this->configureRateLimiting();
        $this->configureGates();
        $this->configureTenancy();
        $this->configureOperations();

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
        RateLimiter::for('csp-report', fn (Request $request) => Limit::perMinute(20)->by((string) $request->ip()));
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)->by('2fa|'.(string) data_get($request->session()->get('login.two_factor'), 'id', '').'|'.$request->ip()));
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(5)->by((string) $request->ip()));
        RateLimiter::for('registration', fn (Request $request) => Limit::perHour(10)->by((string) $request->ip()));
        RateLimiter::for('invitations', fn (Request $request) => Limit::perHour(30)->by($request->user()?->id ?: (string) $request->ip()));
        RateLimiter::for('invitation-accept', fn (Request $request) => Limit::perMinute(10)->by((string) $request->ip()));
        RateLimiter::for('preferences', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->id ?: (string) $request->ip()));
        RateLimiter::for('billing', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: (string) $request->ip()));
        // Customer portal (ADR-0017 §13): per IP, the portal has no users or sessions.
        RateLimiter::for('qr-scan', fn (Request $request) => Limit::perMinute((int) config('qr.rate_limits.scan', 60))->by((string) $request->ip()));
        RateLimiter::for('portal', fn (Request $request) => Limit::perMinute((int) config('qr.rate_limits.public', 120))->by((string) $request->ip()));
        RateLimiter::for('downloads', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->id ?: (string) $request->ip()));
        // Campaigns (ADR-0018 §8): claims per IP, voucher checks per staff member.
        RateLimiter::for('offer-claim', fn (Request $request) => Limit::perMinute((int) config('campaigns.claims_per_minute', 10))->by((string) $request->ip()));
        RateLimiter::for('coupon-check', fn (Request $request) => Limit::perMinute((int) config('campaigns.checks_per_minute', 30))->by($request->user()?->id ?: (string) $request->ip()));
        // Customer verification (ADR-0019 §2): codes asked for and confirmations tried per IP.
        RateLimiter::for('customer-verify-request', fn (Request $request) => Limit::perHour((int) config('customers.verification.requests_per_ip_per_hour', 10))->by((string) $request->ip()));
        RateLimiter::for('customer-verify-confirm', fn (Request $request) => Limit::perHour((int) config('customers.verification.confirms_per_ip_per_hour', 20))->by((string) $request->ip()));
        RateLimiter::for('customer-account', fn (Request $request) => Limit::perMinute(20)->by((string) $request->ip()));
        // Loyalty (ADR-0020): member actions per IP; staff award, redeem and adjust per member.
        RateLimiter::for('loyalty-member', fn (Request $request) => Limit::perMinute(10)->by((string) $request->ip()));
        RateLimiter::for('loyalty-staff', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->id ?: (string) $request->ip()));
        // Phase 11 (ADR-0021): category beacons, feedback per IP, report exports, support.
        RateLimiter::for('portal-beacon', fn (Request $request) => Limit::perMinute(60)->by((string) $request->ip()));
        RateLimiter::for('feedback', fn (Request $request) => Limit::perHour((int) config('operations.feedback_per_ip_per_hour', 10))->by((string) $request->ip()));
        RateLimiter::for('exports', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: (string) $request->ip()));
        RateLimiter::for('support', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: (string) $request->ip()));
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->id ?: (string) $request->ip()));
    }

    /**
     * Gate abilities are permission codes (module.action, SRS §08). One before-hook routes
     * each catalogue code to its own scope's service, so a platform role can never satisfy
     * a tenant ability and vice versa. Catalogue codes are decided here (allow or deny);
     * other abilities fall through to policies and explicit gates.
     */
    private function configureGates(): void
    {
        Gate::policy(TenantMembership::class, TenantMembershipPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(LoyaltyProgram::class, LoyaltyProgramPolicy::class);
        Gate::policy(EmployeeInvitation::class, EmployeeInvitationPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Menu::class, MenuPolicy::class);
        Gate::policy(MenuItem::class, MenuItemPolicy::class);
        Gate::policy(QrCode::class, QrCodePolicy::class);
        Gate::policy(Campaign::class, CampaignPolicy::class);
        // "QRCodeGenerator" would otherwise become <livewire:...q-r-code-generator>.
        Livewire::component('tenant.qr.qr-code-generator', QRCodeGenerator::class);

        Gate::before(function (User $user, string $ability): ?bool {
            return match (PermissionCatalog::scopeOf($ability)) {
                PermissionScope::Platform => $this->app->make(PlatformAccessService::class)->can($user, $ability),
                PermissionScope::Tenant => $this->app->make(TenantAccessService::class)->can($user, $ability),
                null => null,
            };
        });
    }

    /** Scheduled task heartbeat (ADR-0021 §18): the worker records how each task ended. */
    private function configureOperations(): void
    {
        $this->app->singleton(ScheduledTaskMonitor::class);
        $name = fn ($event): string => (string) $event->job->resolveName();
        Event::listen(JobProcessing::class, fn (JobProcessing $e) => $this->app->make(ScheduledTaskMonitor::class)->jobStarting($name($e)));
        Event::listen(JobProcessed::class, function (JobProcessed $e) use ($name): void {
            if (! $e->job->hasFailed()) {
                $this->app->make(ScheduledTaskMonitor::class)->jobFinished($name($e));
            }
        });
        Event::listen(JobFailed::class, fn (JobFailed $e) => $this->app->make(ScheduledTaskMonitor::class)->jobFailed($name($e), $e->exception));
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

        // {role} in workspace routes: a shared system role or this tenant's own custom role,
        // never another tenant's (roles are not covered by the tenant global scope).
        Route::bind('role', fn (string $value) => Role::query()
            ->forTenant((int) $this->app->make(TenantContext::class)->tenantOrFail('role binding')->id)
            ->where('public_id', $value)
            ->firstOrFail());

        // Livewire update requests re-run the original route's tenant middleware.
        // Platform pages: the platform gate and the two-step sign-in requirement (ADR-0022 §1).
        Livewire::addPersistentMiddleware([
            EnsurePlatformUser::class,
            EnsureTwoFactorEnrolled::class,
            ResolveTenant::class,
            EnsureTenantMembership::class,
            EnsureTenantActive::class,
            EnsurePermission::class,
            EnsureBranchAccess::class,
            EnsureSubscriptionActive::class,
            EnsureFeatureEnabled::class,
        ]);

        // Platform billing routes bind across tenants by public id (distinct parameter
        // names so the workspace bindings above never apply).
        Route::bind('billingSubscription', fn (string $value) => TenantSubscription::acrossTenants()->where('public_id', $value)->firstOrFail());
        Route::bind('billingInvoice', fn (string $value) => Invoice::acrossTenants()->where('public_id', $value)->firstOrFail());
        Route::bind('billingPayment', fn (string $value) => Payment::acrossTenants()->where('public_id', $value)->firstOrFail());
    }
}
