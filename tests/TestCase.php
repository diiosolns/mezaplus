<?php

namespace Tests;

use App\DTOs\Tenancy\TenantRegistrationData;
use App\DTOs\Tenancy\TenantRegistrationResult;
use App\Enums\Tenancy\RegistrationSource;
use App\Enums\Tenancy\TenantStatus;
use App\Models\Access\Role;
use App\Models\Billing\SubscriptionPlan;
use App\Models\Menu\Allergen;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Models\Tenancy\TenantMembership;
use App\Models\User;
use App\Services\Access\PlatformAccessService;
use App\Services\Tenancy\TenantRegistrationService;
use App\Support\TenantContext;
use Closure;
use Database\Seeders\AccessCatalogSeeder;
use Database\Seeders\BillingCatalogSeeder;
use Database\Seeders\MenuReferenceSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Views reference Vite assets; tests do not need a built manifest.
        $this->withoutVite();
    }

    protected function seedAccessCatalog(): void
    {
        if (! Role::query()->exists()) {
            $this->seed(AccessCatalogSeeder::class);
        }

        if (! SubscriptionPlan::query()->exists()) {
            $this->seed(BillingCatalogSeeder::class);
        }

        if (! Allergen::query()->exists()) {
            $this->seed(MenuReferenceSeeder::class);
        }
    }

    /** A verified, active user holding a platform role (default: owner). */
    protected function platformOwner(array $attributes = [], string $role = 'owner'): User
    {
        $this->seedAccessCatalog();
        $user = User::factory()->create($attributes);
        app(PlatformAccessService::class)->grantRole($user, $role);

        return $user;
    }

    /**
     * Onboards a restaurant through the real registration service and sets its status.
     */
    protected function registerTenant(array $input = [], ?User $owner = null, TenantStatus $status = TenantStatus::Active): TenantRegistrationResult
    {
        $this->seedAccessCatalog();
        $owner ??= User::factory()->create();
        $name = $input['restaurant_name'] ?? 'Mama '.Str::title(Str::random(6));

        $result = app(TenantRegistrationService::class)->register(TenantRegistrationData::fromInput([
            'restaurant_name' => $name,
            'slug' => $input['slug'] ?? Str::slug($name).'-'.strtolower(Str::random(4)),
            'business_type' => $input['business_type'] ?? 'restaurant',
            'locale' => $input['locale'] ?? 'en',
            'plan' => $input['plan'] ?? null,
            'subscription_start' => $input['subscription_start'] ?? null,
        ], RegistrationSource::Platform, $owner));

        if ($status !== TenantStatus::Active) {
            $result->tenant->forceFill(['status' => $status])->save();
        }

        return $result;
    }

    /**
     * @template T
     *
     * @param  Closure(Tenant): T  $callback
     * @return T
     */
    protected function inTenant(Tenant $tenant, Closure $callback): mixed
    {
        return app(TenantContext::class)->run($tenant, $callback);
    }

    /** Adds a (non-owner) member holding the given system role. */
    protected function addMember(Tenant $tenant, string $roleCode = 'waiter', ?User $user = null, string $status = 'active'): TenantMembership
    {
        $user ??= User::factory()->create();

        return $this->inTenant($tenant, function (Tenant $tenant) use ($user, $roleCode, $status): TenantMembership {
            $membership = TenantMembership::factory()->create(['user_id' => $user->id, 'status' => $status]);
            $role = Role::query()->forTenant($tenant->id)->where('code', $roleCode)->firstOrFail();
            $membership->roles()->attach($role->id, ['tenant_id' => $tenant->id]);

            return $membership;
        });
    }

    /** Adds an active, non-primary branch. */
    protected function addBranch(Tenant $tenant, string $name = 'Second Branch'): Branch
    {
        return $this->inTenant($tenant, fn () => Branch::factory()->create(['name' => $name, 'slug' => Str::slug($name).'-'.strtolower(Str::random(4))]));
    }

    /** Limits a membership to the given branches (branch_scope = selected). */
    protected function limitToBranches(TenantMembership $membership, array $branches): TenantMembership
    {
        return $this->inTenant($membership->tenant, function () use ($membership, $branches): TenantMembership {
            $membership->forceFill(['branch_scope' => 'selected'])->save();
            $membership->branches()->sync(collect($branches)->mapWithKeys(fn (Branch $b) => [$b->id => ['tenant_id' => $membership->tenant_id]])->all());

            return $membership->refresh();
        });
    }

    /** Workspace URL helper. */
    protected function tenantUrl(Tenant $tenant, string $path = ''): string
    {
        return '/app/'.$tenant->slug.($path !== '' ? '/'.ltrim($path, '/') : '');
    }
}
