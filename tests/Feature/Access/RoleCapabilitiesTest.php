<?php

namespace Tests\Feature\Access;

use App\Models\Access\Role;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Support\Access\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Default restaurant roles (SRS §08 matrix, ADR-0013): every seeded role grants exactly the
 * catalogue's permissions, and the Phase 03 screens open or refuse accordingly over HTTP.
 */
class RoleCapabilitiesTest extends TestCase
{
    use RefreshDatabase;

    /** route => permission guarding it */
    private const SCREENS = [
        'employees' => 'employees.view',
        'employees/create' => 'employees.create',
        'roles' => 'roles.view',
        'roles/create' => 'roles.manage',
        'branches' => 'branches.view',
        'branches/create' => 'branches.create',
        'dashboard' => 'dashboard.view',
    ];

    public static function roles(): array
    {
        return array_map(fn (string $code) => [$code], array_combine(
            array_keys(PermissionCatalog::tenantRoles()),
            array_keys(PermissionCatalog::tenantRoles()),
        ));
    }

    private function memberWith(string $role): array
    {
        $r = $this->registerTenant(['slug' => 'roles-test']);
        if ($role === 'owner') {
            return [$r->tenant, $r->owner];
        }

        return [$r->tenant, $this->addMember($r->tenant, $role)->user];
    }

    #[DataProvider('roles')]
    public function test_role_grants_exactly_its_catalogue_permissions(string $role): void
    {
        /** @var Tenant $tenant */
        /** @var User $user */
        [$tenant, $user] = $this->memberWith($role);
        $expected = PermissionCatalog::tenantRoles()[$role]['permissions'];
        $access = app(TenantAccessService::class);

        foreach (array_keys(PermissionCatalog::tenantPermissions()) as $code) {
            $this->assertSame(
                in_array($code, $expected, true),
                $access->can($user, $code, $tenant),
                "{$role} / {$code}",
            );
        }

        // Platform codes never leak into a restaurant role.
        $this->assertFalse($access->can($user, 'platform.access', $tenant));
    }

    #[DataProvider('roles')]
    public function test_role_opens_only_the_screens_it_is_allowed(string $role): void
    {
        [$tenant, $user] = $this->memberWith($role);
        $granted = PermissionCatalog::tenantRoles()[$role]['permissions'];

        foreach (self::SCREENS as $path => $permission) {
            $response = $this->actingAs($user)->get($this->tenantUrl($tenant, $path));
            in_array($permission, $granted, true)
                ? $response->assertOk()
                : $response->assertForbidden();
        }
    }

    public function test_seeded_roles_match_the_catalogue(): void
    {
        $this->seedAccessCatalog();

        foreach (PermissionCatalog::tenantRoles() as $code => $definition) {
            $role = Role::query()->whereNull('tenant_id')->where('code', $code)->where('scope', 'tenant')->firstOrFail();
            $this->assertEqualsCanonicalizing($definition['permissions'], $role->permissions()->pluck('code')->all(), $code);
            $this->assertTrue((bool) $role->is_system);
        }

        foreach (PermissionCatalog::platformRoles() as $code => $definition) {
            $role = Role::query()->whereNull('tenant_id')->where('code', $code)->where('scope', 'platform')->firstOrFail();
            $this->assertEqualsCanonicalizing($definition['permissions'], $role->permissions()->pluck('code')->all(), 'platform '.$code);
        }
    }

    public function test_only_the_owner_role_holds_owner_only_permissions(): void
    {
        foreach (PermissionCatalog::tenantRoles() as $code => $definition) {
            if ($code === 'owner') {
                continue;
            }
            $this->assertSame([], array_intersect($definition['permissions'], PermissionCatalog::OWNER_ONLY), $code);
        }
        $this->assertNotContains('subscription.manage', PermissionCatalog::assignableTenantPermissions());
    }
}
