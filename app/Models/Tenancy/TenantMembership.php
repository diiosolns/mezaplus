<?php

namespace App\Models\Tenancy;

use App\Enums\Access\BranchScope;
use App\Enums\Tenancy\MembershipStatus;
use App\Models\Access\Role;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\User;
use Database\Factories\Tenancy\TenantMembershipFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A user's membership of one restaurant (SRS §07.2). Tenant-owned. Nothing is mass
 * assignable: memberships are created by services only.
 *
 * @property int $id
 * @property string $public_id
 * @property int $tenant_id
 * @property int $user_id
 * @property bool $is_owner
 * @property MembershipStatus $status
 * @property BranchScope $branch_scope
 * @property Carbon|null $joined_at
 * @property Carbon|null $deactivated_at
 * @property int|null $deactivated_by
 * @property-read Tenant $tenant
 * @property-read User $user
 * @property-read EmployeeProfile|null $profile
 */
#[UseFactory(TenantMembershipFactory::class)]
class TenantMembership extends Model
{
    /** @use HasFactory<TenantMembershipFactory> */
    use BelongsToTenant, HasFactory, HasPublicId;

    protected $guarded = ['*'];

    protected $attributes = [
        'is_owner' => false,
        'status' => 'active',
        'branch_scope' => 'all',
        'joined_at' => null,
        'deactivated_at' => null,
        'deactivated_by' => null,
    ];

    protected function casts(): array
    {
        return [
            'is_owner' => 'boolean',
            'status' => MembershipStatus::class,
            'branch_scope' => BranchScope::class,
            'joined_at' => 'datetime',
            'deactivated_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'membership_roles', 'membership_id', 'role_id')
            ->withPivot('tenant_id')
            ->withTimestamps();
    }

    /** @return BelongsToMany<Branch, $this> */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'membership_branches', 'membership_id', 'branch_id')
            ->withPivot('tenant_id')
            ->withTimestamps();
    }

    /** @return HasOne<EmployeeProfile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(EmployeeProfile::class, 'membership_id');
    }

    public function hasAllBranches(): bool
    {
        return $this->is_owner || $this->branch_scope === BranchScope::All;
    }

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active;
    }
}
