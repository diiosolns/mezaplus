<?php

namespace App\Models\Tenancy;

use App\Enums\Tenancy\BranchStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use Database\Factories\Tenancy\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * SRS §07.3 branches (tenant-owned). Basic management in Phase 03; hours, tables and
 * profile details arrive in Phase 05.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $public_id
 * @property string $name
 * @property string $slug
 * @property string|null $address
 * @property string|null $phone
 * @property BranchStatus $status
 * @property bool $is_primary
 */
#[Fillable(['name', 'slug', 'address', 'latitude', 'longitude', 'phone'])]
#[UseFactory(BranchFactory::class)]
class Branch extends Model
{
    /** @use HasFactory<BranchFactory> */
    use BelongsToTenant, HasFactory, HasPublicId;

    protected $attributes = [
        'status' => 'active',
        'is_primary' => false,
        'address' => null,
        'latitude' => null,
        'longitude' => null,
        'phone' => null,
    ];

    protected function casts(): array
    {
        return [
            'status' => BranchStatus::class,
            'is_primary' => 'boolean',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    /** @return BelongsToMany<TenantMembership, $this> */
    public function memberships(): BelongsToMany
    {
        return $this->belongsToMany(TenantMembership::class, 'membership_branches', 'branch_id', 'membership_id')
            ->withPivot('tenant_id')
            ->withTimestamps();
    }

    public function isActive(): bool
    {
        return $this->status === BranchStatus::Active;
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
