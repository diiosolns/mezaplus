<?php

namespace App\Models\Qr;

use App\Enums\Qr\QrCodeStatus;
use App\Enums\Qr\QrCodeType;
use App\Models\Campaign\Campaign;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Restaurant\RestaurantTable;
use App\Models\Tenancy\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * SRS §07.5 qr_codes (ADR-0017). The token is permanent: it is printed, so it never
 * changes; the destination is resolved at every scan. Changes go through QRCodeService.
 *
 * @property int $id
 * @property string $public_id
 * @property string $public_token
 * @property QrCodeType $type
 * @property int|null $branch_id
 * @property int|null $table_id
 * @property int|null $campaign_id
 * @property string $name
 * @property QrCodeStatus $status
 * @property array<string, mixed>|null $design_settings
 * @property Carbon|null $deactivated_at
 */
class QrCode extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $attributes = [
        'status' => 'active',
        'design_settings' => null,
    ];

    protected $hidden = ['public_token'];

    protected function casts(): array
    {
        return [
            'type' => QrCodeType::class,
            'status' => QrCodeStatus::class,
            'design_settings' => 'array',
            'deactivated_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function isActive(): bool
    {
        return $this->status === QrCodeStatus::Active;
    }

    /** The permanent address printed in the code. */
    public function url(): string
    {
        return route('customer.qr', $this->public_token);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<RestaurantTable, $this> */
    public function table(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class, 'table_id');
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return HasMany<QrScanEvent, $this> */
    public function scans(): HasMany
    {
        return $this->hasMany(QrScanEvent::class);
    }
}
