<?php

namespace App\Models\Platform;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Platform-wide setting (SRS §07.1). Read and written only through PlatformSettingsService.
 *
 * @property string $setting_key
 * @property mixed $setting_value
 * @property int|null $updated_by
 */
#[Table('platform_settings')]
#[Fillable(['setting_key', 'setting_value', 'updated_by'])]
class PlatformSetting extends Model
{
    protected function casts(): array
    {
        return [
            'setting_value' => 'json',
        ];
    }
}
