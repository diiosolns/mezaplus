<?php

namespace App\Models\Restaurant;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Tenancy\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SRS §07.3 branch_hour_exceptions: special hours (or closed) on one local date, replacing
 * the regular hours of that date.
 *
 * @property int $branch_id
 * @property string $public_id
 * @property CarbonImmutable $date
 * @property string|null $opens_at
 * @property string|null $closes_at
 * @property bool $is_closed
 * @property string|null $note
 */
class BranchHourException extends Model
{
    use BelongsToTenant, HasPublicId;

    protected function casts(): array
    {
        return ['date' => 'immutable_date', 'is_closed' => 'boolean'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
