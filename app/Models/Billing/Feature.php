<?php

namespace App\Models\Billing;

use App\Enums\Billing\FeatureType;
use Illuminate\Database\Eloquent\Model;

/**
 * SRS §07.1 features. Codes come from config/features.php (exactly the SRS §11.3 codes).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property FeatureType $type
 */
class Feature extends Model
{
    protected $guarded = ['*'];

    protected $attributes = ['description' => null, 'type' => 'boolean'];

    protected function casts(): array
    {
        return ['type' => FeatureType::class];
    }

    public function isLimit(): bool
    {
        return $this->type === FeatureType::Limit;
    }
}
