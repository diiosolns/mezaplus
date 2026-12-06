<?php

namespace App\Models\Tenancy;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * SRS §07.1 tenant_settings (tenant-owned).
 *
 * @property string $setting_key
 * @property mixed $setting_value
 */
#[Fillable(['setting_key', 'setting_value'])]
class TenantSetting extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['setting_value' => 'json'];
    }
}
