<?php

namespace App\Services\Access;

use App\Enums\Access\PermissionScope;
use App\Exceptions\Domain\LastPlatformOwner;
use App\Models\Access\Role;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Support\Access\PermissionCatalog;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Platform (MezaPlus staff) authorization from platform_user_roles (ADR-0010).
 * Fails closed: unknown codes, tenant codes, inactive or unverified users are denied.
 * Restaurant memberships never grant platform permissions, and platform roles never grant
 * restaurant permissions (TenantAccessService).
 */
class PlatformAccessService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * Ids of active platform users holding a platform permission (for notifications).
     *
     * @return list<int>
     */
    public function userIdsWith(string $permission): array
    {
        return DB::table('platform_user_roles')
            ->join('roles', 'roles.id', '=', 'platform_user_roles.role_id')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->join('users', 'users.id', '=', 'platform_user_roles.user_id')
            ->where('roles.scope', PermissionScope::Platform->value)->whereNull('roles.tenant_id')
            ->where('permissions.scope', PermissionScope::Platform->value)->where('permissions.code', $permission)
            ->where('users.status', 'active')->whereNotNull('users.email_verified_at')
            ->distinct()->orderBy('users.id')->pluck('users.id')->map(fn ($id): int => (int) $id)->all();
    }

    public function can(?User $user, string $permission): bool
    {
        if ($user === null || ! $user->isActive() || ! $user->hasVerifiedEmail()) {
            return false;
        }

        if (PermissionCatalog::scopeOf($permission) !== PermissionScope::Platform) {
            return false;
        }

        return DB::table('platform_user_roles')
            ->join('roles', 'roles.id', '=', 'platform_user_roles.role_id')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('platform_user_roles.user_id', $user->id)
            ->where('roles.scope', PermissionScope::Platform->value)
            ->whereNull('roles.tenant_id')
            ->where('permissions.scope', PermissionScope::Platform->value)
            ->where('permissions.code', $permission)
            ->exists();
    }

    public function grantRole(User $user, string $roleCode, ?User $grantedBy = null): Role
    {
        $role = Role::query()->platform()->where('code', $roleCode)->first()
            ?? throw new InvalidArgumentException("Unknown platform role [{$roleCode}]. Run the ProductionSeeder first.");

        DB::transaction(function () use ($user, $role, $grantedBy): void {
            $attached = $user->platformRoles()->syncWithoutDetaching([$role->id => ['granted_by' => $grantedBy?->id]]);

            if ($attached['attached'] !== []) {
                $this->audit->record('platform.role.granted', $user, ['role' => $role->code], actor: $grantedBy);
            }
        });

        return $role;
    }

    public function revokeRole(User $user, string $roleCode, ?User $revokedBy = null): void
    {
        $role = Role::query()->platform()->where('code', $roleCode)->first();

        if ($role === null) {
            return;
        }

        DB::transaction(function () use ($user, $role, $revokedBy): void {
            if ($role->code === PermissionCatalog::PLATFORM_OWNER) {
                // Lock every Owner assignment so two concurrent revokes cannot both pass the check.
                $owners = DB::table('platform_user_roles')->where('role_id', $role->id)->lockForUpdate()->pluck('user_id');

                if ($owners->contains($user->id) && $owners->count() <= 1) {
                    throw new LastPlatformOwner;
                }
            }

            if ($user->platformRoles()->detach($role->id) > 0) {
                $this->audit->record('platform.role.revoked', $user, ['role' => $role->code], actor: $revokedBy);
            }
        });
    }
}
