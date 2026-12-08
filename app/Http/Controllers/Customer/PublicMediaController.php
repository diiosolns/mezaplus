<?php

namespace App\Http\Controllers\Customer;

use App\Enums\Campaign\CampaignStatus;
use App\Enums\Loyalty\ProgramStatus;
use App\Enums\Loyalty\RewardStatus;
use App\Enums\Menu\CategoryStatus;
use App\Enums\Menu\MenuItemStatus;
use App\Enums\Restaurant\MediaPurpose;
use App\Http\Controllers\Controller;
use App\Models\Campaign\Campaign;
use App\Models\Loyalty\LoyaltyProgram;
use App\Models\Loyalty\LoyaltyReward;
use App\Models\Media\MediaAsset;
use App\Models\Menu\MenuCategory;
use App\Models\Menu\MenuItem;
use App\Models\Menu\MenuItemImage;
use App\Models\Restaurant\RestaurantProfile;
use App\Services\Qr\PublicPortal;
use GdImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * GET /r/{restaurant}/media/{media}[/thumb] (ADR-0017 §15): public images of a restaurant
 * whose menu is visible. Only the logo, the cover, photos of active items and images of
 * active categories are served; anything else (another restaurant's media, a hidden item's
 * photo, unknown ids) is 404. "thumb" is a 480 px WebP made on first request and kept.
 */
class PublicMediaController extends Controller
{
    public function __invoke(Request $request, PublicPortal $portal, string $restaurant, string $media, ?string $variant = null): Response
    {
        $tenant = $portal->tenant($restaurant);
        abort_if($tenant === null || ! $portal->visible($tenant) || preg_match('/^[0-9A-Z]{26}$/', $media) !== 1, 404);
        abort_unless($variant === null || $variant === 'thumb', 404);

        $asset = MediaAsset::query()->where('public_id', $media)->first();
        abort_if($asset === null || ! $this->isPublic($asset), 404);

        $disk = Storage::disk($asset->disk);
        $path = $asset->path;
        if ($variant === 'thumb') {
            $path = $this->thumbnail($asset) ?? $path;
        }
        abort_unless($disk->exists($path), 404);

        $etag = '"'.$asset->checksum.($path !== $asset->path ? '-t' : '').'"';
        $headers = [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'public, max-age='.(int) config('qr.image_cache_seconds', 604800),
            'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ];

        if ($request->headers->get('If-None-Match') === $etag) {
            return response('', 304, $headers);
        }

        return response((string) $disk->get($path), 200, $headers);
    }

    private function isPublic(MediaAsset $asset): bool
    {
        return match ($asset->purpose) {
            MediaPurpose::Logo, MediaPurpose::Cover => RestaurantProfile::query()
                ->where(fn ($q) => $q->where('logo_media_id', $asset->id)->orWhere('cover_media_id', $asset->id))->exists(),
            MediaPurpose::MenuItem => MenuItemImage::query()->where('media_id', $asset->id)
                ->whereIn('menu_item_id', MenuItem::query()->select('id')->where('status', MenuItemStatus::Active->value))->exists(),
            MediaPurpose::Category => MenuCategory::query()->where('image_id', $asset->id)
                ->where('status', CategoryStatus::Active->value)->exists(),
            // Offer banners while the offer is published (ADR-0018 §17).
            MediaPurpose::CampaignBanner => Campaign::query()->where('banner_id', $asset->id)
                ->whereIn('status', [CampaignStatus::Scheduled->value, CampaignStatus::Active->value])->exists(),
            // Reward images while the reward is offered by a live programme (ADR-0020).
            MediaPurpose::LoyaltyReward => LoyaltyReward::query()->where('image_id', $asset->id)
                ->where('status', RewardStatus::Active->value)
                ->whereIn('program_id', LoyaltyProgram::query()->select('id')->whereIn('status', [ProgramStatus::Active->value, ProgramStatus::Paused->value]))->exists(),
        };
    }

    /** Path of the lightweight variant, created once; null when it cannot be made. */
    private function thumbnail(MediaAsset $asset): ?string
    {
        $width = (int) config('qr.thumbnail_width', 480);
        if ($asset->width <= $width) {
            return null;
        }

        $disk = Storage::disk($asset->disk);
        $path = preg_replace('/\.webp$/', '-w'.$width.'.webp', $asset->path) ?? $asset->path;
        if ($disk->exists($path)) {
            return $path;
        }

        try {
            $source = @imagecreatefromstring((string) $disk->get($asset->path));
            if (! $source instanceof GdImage) {
                return null;
            }
            $height = max(1, (int) round($asset->height * $width / $asset->width));
            $thumb = imagecreatetruecolor($width, $height);
            imagealphablending($thumb, false);
            imagesavealpha($thumb, true);
            imagecopyresampled($thumb, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));
            ob_start();
            imagewebp($thumb, null, 78);
            $bytes = (string) ob_get_clean();
            imagedestroy($source);
            imagedestroy($thumb);

            return $bytes !== '' && $disk->put($path, $bytes, ['visibility' => 'private']) ? $path : null;
        } catch (Throwable) {
            return null;
        }
    }
}
