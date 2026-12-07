<?php

namespace App\Models\Media;

use App\Enums\Restaurant\MediaPurpose;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SRS §07.3 media_assets (tenant-owned). Created only by MediaService; the stored file is a
 * re-encoded image on a private disk, reached through the authorised media route.
 *
 * @property int $id
 * @property string $public_id
 * @property MediaPurpose $purpose
 * @property string $disk
 * @property string $path
 * @property string $mime_type
 * @property int $size
 * @property int $width
 * @property int $height
 * @property string $checksum
 * @property string|null $alt_text
 * @property int|null $uploaded_by
 */
class MediaAsset extends Model
{
    use BelongsToTenant, HasPublicId;

    protected function casts(): array
    {
        return [
            'purpose' => MediaPurpose::class,
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
