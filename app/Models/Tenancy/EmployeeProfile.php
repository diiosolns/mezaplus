<?php

namespace App\Models\Tenancy;

use App\Enums\Tenancy\EmploymentStatus;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SRS §07.2 employee_profiles: restaurant-specific staff details (tenant-owned).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $membership_id
 * @property string|null $employee_number
 * @property string|null $job_title
 * @property string|null $phone
 * @property EmploymentStatus $employment_status
 */
#[Fillable(['employee_number', 'job_title', 'phone'])]
class EmployeeProfile extends Model
{
    use BelongsToTenant;

    protected $attributes = [
        'employee_number' => null,
        'job_title' => null,
        'phone' => null,
        'employment_status' => 'active',
    ];

    protected function casts(): array
    {
        return ['employment_status' => EmploymentStatus::class];
    }

    /** @return BelongsTo<TenantMembership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'membership_id');
    }
}
