<?php

namespace Database\Seeders;

use App\Enums\Access\PermissionScope;
use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Support\Access\PermissionCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the permission catalogue and the system roles (SRS §08) from PermissionCatalog.
 *
 * Idempotent. System roles are defined in code and are not editable in the application,
 * so their permission sets are synchronised to the catalogue on every run. Custom tenant
 * roles (Phase 03, tenant_id set) are never touched.
 */
class AccessCatalogSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->seedPermissions(PermissionScope::Platform, PermissionCatalog::platformPermissions());
            $this->seedPermissions(PermissionScope::Tenant, PermissionCatalog::tenantPermissions());

            $this->seedRoles(PermissionScope::Platform, PermissionCatalog::platformRoles());
            $this->seedRoles(PermissionScope::Tenant, PermissionCatalog::tenantRoles());
        });
    }

    /** @param  array<string, array{0: string, 1: string}>  $permissions */
    private function seedPermissions(PermissionScope $scope, array $permissions): void
    {
        foreach ($permissions as $code => [$name, $module]) {
            Permission::query()->updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'module' => $module, 'scope' => $scope],
            );
        }
    }

    /** @param  array<string, array{name: string, permissions: list<string>}>  $roles */
    private function seedRoles(PermissionScope $scope, array $roles): void
    {
        foreach ($roles as $code => $definition) {
            $role = Role::query()->whereNull('tenant_id')->where('scope', $scope->value)->where('code', $code)->first()
                ?? new Role(['code' => $code, 'scope' => $scope]);

            $role->name = $definition['name'];
            $role->is_system = true;
            $role->save();

            $ids = Permission::query()
                ->where('scope', $scope->value)
                ->whereIn('code', $definition['permissions'])
                ->pluck('id')
                ->all();

            $role->permissions()->sync($ids);
        }
    }
}
