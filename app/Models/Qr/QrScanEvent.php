<?php

namespace App\Models\Qr;

use App\Enums\Qr\DeviceType;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** SRS §07.5 qr_scan_events: append-only; a scan is not proof of a visit or purchase (SRS §04). */
class QrScanEvent extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['device_type' => DeviceType::class, 'scanned_at' => 'datetime'];
    }
}
