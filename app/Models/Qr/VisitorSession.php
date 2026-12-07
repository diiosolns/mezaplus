<?php

namespace App\Models\Qr;

use App\Enums\Qr\DeviceType;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * SRS §07.5 visitor_sessions (ADR-0017): one row per browser per restaurant. public_id is
 * an HMAC of the visitor cookie and the tenant; nothing else identifies the browser.
 *
 * @property int $id
 * @property string $public_id
 * @property Carbon $first_seen_at
 * @property Carbon $last_seen_at
 * @property Carbon $expires_at
 */
class VisitorSession extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'device_type' => DeviceType::class,
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
