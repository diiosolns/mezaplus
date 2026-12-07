<?php

namespace App\Services\Media;

use App\Enums\Restaurant\MediaPurpose;
use App\Exceptions\Restaurant\UnsafeUpload;
use App\Models\Media\MediaAsset;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Support\TenantContext;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * SRS §10 MediaService / §12 uploads (ADR-0015).
 *
 * store():
 *  1. size limit; real type from the file content (finfo), never the name or browser type;
 *  2. image header (getimagesize) must agree with that type; dimensions within the
 *     decompression-bomb limits and the purpose's minimum, checked before decoding;
 *  3. decode with GD, apply the JPEG camera orientation, resize to the purpose's box;
 *  4. re-encode as WebP: the stored file contains pixels only (no EXIF/GPS, comments,
 *     colour profiles or appended payloads), so a polyglot upload cannot survive;
 *  5. write to the private disk under tenants/{tenant public id}/media/{ulid}.webp and
 *     record the asset in the current tenant.
 * Nothing uploaded is executed, included or served from the web root.
 */
class MediaService
{
    private const TYPES = [
        'image/jpeg' => IMAGETYPE_JPEG,
        'image/png' => IMAGETYPE_PNG,
        'image/webp' => IMAGETYPE_WEBP,
    ];

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
    ) {}

    public function store(UploadedFile $file, MediaPurpose $purpose, User $actor, ?string $altText = null): MediaAsset
    {
        $tenant = $this->context->tenantOrFail('store media');
        $image = $this->decode($file, $purpose);

        try {
            $bytes = $this->encode($this->fit($image, $purpose));
        } finally {
            imagedestroy($image);
        }

        $disk = (string) config('media.disk');
        $path = 'tenants/'.$tenant->public_id.'/media/'.Str::lower((string) Str::ulid()).'.webp';
        [$width, $height] = $this->dimensions($bytes);

        if (! Storage::disk($disk)->put($path, $bytes, ['visibility' => 'private'])) {
            throw new UnsafeUpload(__('The image could not be saved. Please try again.'));
        }

        try {
            return DB::transaction(function () use ($purpose, $disk, $path, $bytes, $width, $height, $altText, $actor): MediaAsset {
                $asset = new MediaAsset;
                $asset->forceFill([
                    'purpose' => $purpose,
                    'disk' => $disk,
                    'path' => $path,
                    'mime_type' => 'image/webp',
                    'size' => strlen($bytes),
                    'width' => $width,
                    'height' => $height,
                    'checksum' => hash('sha256', $bytes),
                    'alt_text' => $altText !== null && trim($altText) !== '' ? trim($altText) : null,
                    'uploaded_by' => $actor->id,
                ])->save();

                $this->audit->record('media.uploaded', $asset, ['purpose' => $purpose->value, 'size' => $asset->size, 'width' => $width, 'height' => $height], actor: $actor);

                return $asset;
            });
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path);

            throw $e;
        }
    }

    /** Deletes the asset row now and its file after commit. Callers remove references first. */
    public function delete(MediaAsset $asset, User $actor): void
    {
        $disk = $asset->disk;
        $path = $asset->path;

        DB::transaction(function () use ($asset, $actor, $disk, $path): void {
            $this->audit->record('media.deleted', $asset, ['purpose' => $asset->purpose->value], actor: $actor);
            $asset->delete();
            // The public portal may have made a lightweight variant (ADR-0017): remove it too.
            $variant = preg_replace('/\.webp$/', '-w'.(int) config('qr.thumbnail_width', 480).'.webp', $path) ?? $path;
            DB::afterCommit(fn () => Storage::disk($disk)->delete(array_unique([$path, $variant])));
        });
    }

    /** @return array{0: int, 1: int} */
    private function dimensions(string $bytes): array
    {
        $info = getimagesizefromstring($bytes);

        return [(int) ($info[0] ?? 0), (int) ($info[1] ?? 0)];
    }

    private function decode(UploadedFile $file, MediaPurpose $purpose): GdImage
    {
        if (! $file->isValid()) {
            throw new UnsafeUpload(__('The upload failed. Please try again.'));
        }

        $path = (string) $file->getRealPath();
        $size = (int) @filesize($path);
        if ($size <= 0 || $size > (int) config('media.max_upload_kb') * 1024) {
            throw new UnsafeUpload(__('The image must be smaller than :size MB.', ['size' => round((int) config('media.max_upload_kb') / 1024, 1)]));
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (! in_array($mime, (array) config('media.accepted_mimes'), true) || ! isset(self::TYPES[$mime])) {
            throw new UnsafeUpload(__('Upload a JPEG, PNG or WebP image.'));
        }

        $info = @getimagesize($path);
        if ($info === false || ($info[2] ?? null) !== self::TYPES[$mime]) {
            throw new UnsafeUpload(__('The file is not a valid image.'));
        }

        [$width, $height] = [(int) $info[0], (int) $info[1]];
        $maxSide = (int) config('media.max_input_side');
        if ($width < 1 || $height < 1 || $width > $maxSide || $height > $maxSide || $width * $height > (int) config('media.max_input_pixels')) {
            throw new UnsafeUpload(__('The image is too large. Use at most :side pixels on each side.', ['side' => $maxSide]));
        }

        $rules = $this->rules($purpose);
        if ($width < $rules['min_width'] || $height < $rules['min_height']) {
            throw new UnsafeUpload(__('The image must be at least :width × :height pixels.', ['width' => $rules['min_width'], 'height' => $rules['min_height']]));
        }

        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => @imagecreatefromwebp($path),
        };

        if (! $image instanceof GdImage) {
            throw new UnsafeUpload(__('The file is not a valid image.'));
        }

        return $mime === 'image/jpeg' ? $this->orient($image, $path) : $image;
    }

    /** Applies the EXIF orientation of camera photos before the metadata is discarded. */
    private function orient(GdImage $image, string $path): GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($path) : false;
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $rotated = match ($orientation) {
            3, 4 => imagerotate($image, 180, 0),
            5, 6 => imagerotate($image, -90, 0),
            7, 8 => imagerotate($image, 90, 0),
            default => $image,
        };

        if ($rotated instanceof GdImage && $rotated !== $image) {
            imagedestroy($image);
            $image = $rotated;
        }

        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }

    /** Scales down (never up) to fit the purpose's box, keeping transparency. */
    private function fit(GdImage $image, MediaPurpose $purpose): GdImage
    {
        $rules = $this->rules($purpose);
        [$width, $height] = [imagesx($image), imagesy($image)];
        $scale = min(1, $rules['max_width'] / $width, $rules['max_height'] / $height);
        [$newWidth, $newHeight] = [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $canvas;
    }

    private function encode(GdImage $image): string
    {
        ob_start();

        try {
            $ok = imagewebp($image, null, (int) config('media.quality'));
        } finally {
            $bytes = (string) ob_get_clean();
            imagedestroy($image);
        }

        if (! $ok || $bytes === '') {
            throw new UnsafeUpload(__('The image could not be processed.'));
        }

        return $bytes;
    }

    /** @return array{min_width: int, min_height: int, max_width: int, max_height: int} */
    private function rules(MediaPurpose $purpose): array
    {
        return array_map('intval', (array) config('media.purposes.'.$purpose->value));
    }
}
