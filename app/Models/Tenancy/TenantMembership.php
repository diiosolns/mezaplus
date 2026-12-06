<?php

namespace App\Models\Tenancy;

use App\Enums\Tenancy\MembershipStatus;
use App\Models\Access\Role;
use App\Models\Concerns\BelongsToTenant;
use App\Models\User;
use Database\Factories\Tenancy\TenantMembershipFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A user's membership of one restaurant (SRS §07.2). Tenant-owned. Nothing is mass
 * assignable: memberships are created by services only.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property bool $is_owner
 * @property MembershipStatus $status
 * @property Carbon|null $joined_at
 * @property-read Tenant $tenant
 * @property-read User $user
 */
#[UseFactory(TenantMembershipFactory::class)]
class TenantMembership extends Model
{
    /** @use HasFactory<TenantMembershipFactory> */
    use BelongsToTenant, HasFactory;

    protected $guarded = ['*'];

    protected $attributes = [
        'is_owner' => false,
        'status' => 'active',
        'joined_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'is_owner' => 'boolean',
            'status' => MembershipStatus::class,
            'joined_at' => 'datetime',
        ];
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

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active;
    }
}
