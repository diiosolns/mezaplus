<?php

namespace App\Models\Access;

use App\Enums\Access\PermissionScope;
use App\Models\Concerns\HasPublicId;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * SRS §07.2 roles. tenant_id NULL = platform role or shared system restaurant role;
 * tenant_id set = a restaurant's custom role (ADR-0013). Not tenant-scoped by the global
 * scope because system roles are shared; use the forTenant() scope. Route key: public_id.
 *
 * @property int $id
 * @property string $public_id
 * @property int|null $tenant_id
 * @property string $name
 * @property string $code
 * @property PermissionScope $scope
 * @property bool $is_system
 * @property string|null $description
 */
#[Fillable(['name', 'code', 'scope', 'description'])]
class Role extends Model
{
    use HasPublicId;

    protected $attributes = [
        'is_system' => false,
        'description' => null,
    ];

    protected function casts(): array
    {
        return [
            'scope' => PermissionScope::class,
            'is_system' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function isCustom(): bool
    {
        return $this->tenant_id !== null && ! $this->is_system;
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsToMany<Permission, $this> */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions')->withTimestamps();
    }

    /** @return BelongsToMany<User, $this> */
    public function platformUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'platform_user_roles')->withPivot('granted_by')->withTimestamps();
    }

    /**
     * Roles usable inside a tenant: shared system tenant roles plus the tenant's own.
     *
     * @param  Builder<Role>  $query
     */
    public function scopeForTenant(Builder $query, int $tenantId): void
    {
        $query->where('scope', PermissionScope::Tenant->value)
            ->where(fn (Builder $q) => $q->whereNull('tenant_id')->orWhere('tenant_id', $tenantId));
    }

    /** @param  Builder<Role>  $query */
    public function scopePlatform(Builder $query): void
    {
        $query->where('scope', PermissionScope::Platform->value)->whereNull('tenant_id');
    }
}
