<?php

namespace App\Models\Campaign;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * SRS §07.6 campaign_schedules: local times in tenants.timezone, start before end on the same
 * day (ADR-0018 §1). A campaign without schedules runs all day.
 *
 * @property int $day_of_week ISO 1 = Monday … 7 = Sunday
 * @property string $starts_at
 * @property string $ends_at
 */
class CampaignSchedule extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['day_of_week' => 'integer'];
    }
}
