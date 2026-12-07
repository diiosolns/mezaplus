<?php

namespace App\Models\Qr;

use App\Enums\Qr\EngagementEventType;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** SRS §07.5 engagement_events: append-only, privacy-conscious (no IP, user agent or search words). */
class EngagementEvent extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['event_type' => EngagementEventType::class, 'occurred_at' => 'datetime'];
    }
}
