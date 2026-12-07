<?php

namespace App\Models\Menu;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * SRS §07.4 menu_schedules: local times in tenants.timezone; ends_at <= starts_at runs past
 * midnight. A menu without schedules is always available (ADR-0016).
 *
 * @property int $menu_id
 * @property int $day_of_week ISO 1 = Monday … 7 = Sunday
 * @property string $starts_at
 * @property string $ends_at
 */
class MenuSchedule extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['day_of_week' => 'integer'];
    }
}
