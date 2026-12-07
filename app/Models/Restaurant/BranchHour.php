<?php

namespace App\Models\Restaurant;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Tenancy\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SRS §07.3 branch_hours: one opening period (local time; closes_at <= opens_at runs past
 * midnight). Written only by BranchHoursService, which replaces a branch's week at once.
 *
 * @property int $branch_id
 * @property int $day_of_week ISO 1 = Monday ... 7 = Sunday
 * @property string|null $opens_at HH:MM:SS
 * @property string|null $closes_at HH:MM:SS
 * @property bool $is_closed
 */
class BranchHour extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['day_of_week' => 'integer', 'is_closed' => 'boolean'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
