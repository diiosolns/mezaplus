<?php

namespace App\Services\Tenancy;

use App\DTOs\Tenancy\TenantRegistrationData;
use App\DTOs\Tenancy\TenantRegistrationResult;
use App\Enums\Tenancy\RegistrationSource;
use App\Enums\Tenancy\TenantStatus;
use App\Events\Tenancy\TenantRegistered;
use App\Exceptions\Billing\BillingRuleViolation;
use App\Exceptions\Tenancy\OwnerEmailTaken;
use App\Exceptions\Tenancy\SlugUnavailable;
use App\Models\Access\Role;
use App\Models\Billing\SubscriptionPlan;
use App\Models\Menu\Menu;
use App\Models\Restaurant\RestaurantBranding;
use App\Models\Restaurant\RestaurantProfile;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Models\Tenancy\TenantMembership;
use App\Models\Tenancy\TenantSetting;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Billing\SubscriptionService;
use App\Services\Menu\DietaryTagService;
use App\Support\Access\PermissionCatalog;
use App\Support\Tenancy\TenantSlug;
use App\Support\TenantContext;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * SRS §03/§10 TenantRegistrationService::register(): restaurant onboarding.
 *
 * Everything happens in ONE database transaction — owner account (when new), tenant,
 * default settings, owner membership + system Owner role, primary branch, draft menu, the
 * subscription (trial, or paid with its first invoice — ADR-0014) and the audit record. Any failure rolls all of it back. Side effects (TenantRegistered,
 * email verification, password-set link) are dispatched only after commit.
 *
 * Concurrency: two registrations racing for one slug are serialised by the unique index
 * tenants_slug_uq; the loser gets SlugUnavailable and its whole transaction (including a
 * newly created owner account) is rolled back.
 */
class TenantRegistrationService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
        private readonly SubscriptionService $subscriptions,
        private readonly DietaryTagService $dietaryTags,
    ) {}

    public function register(TenantRegistrationData $data, ?User $actor = null): TenantRegistrationResult
    {
        if (! TenantSlug::isWellFormed($data->slug) || TenantSlug::isReserved($data->slug)) {
            throw new SlugUnavailable($data->slug);
        }

        try {
            return DB::transaction(fn (): TenantRegistrationResult => $this->registerWithinTransaction($data, $actor));
        } catch (UniqueConstraintViolationException $e) {
            throw match (true) {
                str_contains($e->getMessage(), 'tenants_slug_uq') => new SlugUnavailable($data->slug),
                str_contains($e->getMessage(), 'users_email_uq') => new OwnerEmailTaken,
                default => $e,
            };
        }
    }

    private function registerWithinTransaction(TenantRegistrationData $data, ?User $actor): TenantRegistrationResult
    {
        [$owner, $ownerCreated] = $this->resolveOwner($data);

        $tenant = new Tenant([
            'name' => $data->restaurantName,
            'slug' => $data->slug,
            'business_type' => $data->businessType,
            'timezone' => $data->timezone,
            'currency' => $data->currency,
            'locale' => $data->locale,
        ]);
        $tenant->forceFill($this->initialStatus($data->source));
        $tenant->save();

        return $this->context->run($tenant, function (Tenant $tenant) use ($data, $actor, $owner, $ownerCreated): TenantRegistrationResult {
            foreach ($this->defaultSettings($data, $actor) as $key => $value) {
                TenantSetting::query()->create(['setting_key' => $key, 'setting_value' => $value]);
            }

            $membership = new TenantMembership;
            $membership->forceFill([
                'user_id' => $owner->id,
                'is_owner' => true,
                'status' => 'active',
                'joined_at' => now(),
            ])->save();

            $ownerRole = Role::query()->forTenant($tenant->id)
                ->where('code', PermissionCatalog::TENANT_OWNER)
                ->where('is_system', true)
                ->first() ?? throw new RuntimeException('The access catalogue is not seeded (run: php artisan db:seed --class=ProductionSeeder --force).');
            $membership->roles()->attach($ownerRole->id, ['tenant_id' => $tenant->id]);

            $branch = new Branch(['name' => __('Main Branch', [], $data->locale), 'slug' => 'main']);
            $branch->forceFill(['is_primary' => true, 'status' => 'active'])->save();

            $menu = new Menu(['name' => __('Main Menu', [], $data->locale), 'slug' => 'main-menu']);
            $menu->forceFill(['status' => 'draft'])->save();

            // Restaurant profile and default branding (Phase 05, ADR-0015).
            $profile = new RestaurantProfile;
            $profile->forceFill(['display_name' => $tenant->name])->save();
            (new RestaurantBranding)->save();

            // Default dietary tags for menu items (Phase 06, ADR-0016).
            $this->dietaryTags->ensureDefaults();

            // Billing (ADR-0014): trial on the chosen plan, or a paid period with its first
            // invoice when the platform starts the restaurant as active-paid.
            $plan = $this->plan($data);
            $data->startsPaid()
                ? $this->subscriptions->startPaid($tenant, $plan, $actor ?? $owner)
                : $this->subscriptions->startTrial($tenant, $plan, $actor ?? $owner);

            $this->audit->record('tenant.registered', $tenant, [
                'source' => $data->source->value,
                'slug' => $tenant->slug,
                'status' => $tenant->status->value,
                'owner_id' => $owner->id,
                'owner_created' => $ownerCreated,
                'plan' => $plan->code,
            ], tenantId: $tenant->id, actor: $actor ?? $owner);

            TenantRegistered::dispatch($tenant->id, $owner->id, $data->source->value, $ownerCreated);

            if ($ownerCreated) {
                $this->afterCommitForNewOwner($owner, $data->source);
            }

            return new TenantRegistrationResult($tenant, $owner, $membership, $branch, $menu, $ownerCreated);
        });
    }

    private function plan(TenantRegistrationData $data): SubscriptionPlan
    {
        $code = $data->planCode ?? (string) config('billing.default_plan', 'business');
        $plan = SubscriptionPlan::query()->with('prices')->where('code', $code)->first();

        if ($plan === null && $data->planCode === null) {
            throw new RuntimeException('The billing catalogue is not seeded (run: php artisan db:seed --class=ProductionSeeder --force).');
        }

        if ($plan === null || ! $plan->isAvailable() || ($data->source !== RegistrationSource::Platform && ! $plan->is_public)) {
            throw new BillingRuleViolation(__('This plan is not available.'));
        }

        return $plan;
    }

    /** @return array{0: User, 1: bool} */
    private function resolveOwner(TenantRegistrationData $data): array
    {
        if ($data->existingOwner !== null) {
            return [$data->existingOwner, false];
        }

        $email = strtolower(trim((string) $data->ownerEmail));

        if (User::query()->where('email', $email)->exists()) {
            throw new OwnerEmailTaken;
        }

        $owner = new User([
            'name' => (string) $data->ownerName,
            'email' => $email,
            'phone' => $data->ownerPhone,
            // Platform-created owners set their own password from the emailed link.
            'password' => $data->ownerPassword ?? Str::password(40),
            'locale' => $data->locale,
        ]);
        $owner->save();

        return [$owner, true];
    }

    /** @return array<string, mixed> */
    private function initialStatus(RegistrationSource $source): array
    {
        $autoActivate = $source === RegistrationSource::Platform
            || ! config('tenancy.registration.requires_approval', true);

        return $autoActivate
            ? ['status' => TenantStatus::Active, 'approved_at' => now(), 'activated_at' => now()]
            : ['status' => TenantStatus::Pending];
    }

    /** @return array<string, mixed> */
    private function defaultSettings(TenantRegistrationData $data, ?User $actor): array
    {
        return [
            'onboarding.plan_intent' => $data->planIntent,
            'onboarding.plan' => $data->planCode ?? (string) config('billing.default_plan', 'business'),
            'onboarding.source' => $data->source->value,
            'onboarding.registered_by' => $actor?->id,
            'onboarding.checklist_dismissed' => false,
        ];
    }

    private function afterCommitForNewOwner(User $owner, RegistrationSource $source): void
    {
        DB::afterCommit(function () use ($owner, $source): void {
            if ($source === RegistrationSource::SelfService) {
                event(new Registered($owner)); // sends the email verification link
            } else {
                Password::broker()->sendResetLink(['email' => $owner->email]); // "set your password"
            }
        });
    }
}
