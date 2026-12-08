<?php

namespace App\Models\Analytics;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Tenancy\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * SRS §07.5 analytics_daily (ADR-0021 §1–3): one value per restaurant, local day, metric,
 * branch (NULL = whole restaurant) and dimension. Written only by AnalyticsService, which
 * replaces a whole restaurant day at a time.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $branch_id
 * @property int $branch_key
 * @property Carbon $metric_date
 * @property string $metric_code
 * @property string $dimension_key
 * @property string $metric_value
 * @property Carbon $computed_at
 */
class AnalyticsDaily extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $table = 'analytics_daily';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'metric_date' => 'date',
            'metric_value' => 'decimal:2',
            'computed_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
