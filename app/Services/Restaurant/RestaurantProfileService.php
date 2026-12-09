<?php

namespace App\Services\Restaurant;

use App\Enums\Restaurant\MediaPurpose;
use App\Enums\Restaurant\SocialPlatform;
use App\Exceptions\Restaurant\RestaurantRuleViolation;
use App\Models\Media\MediaAsset;
use App\Models\Restaurant\RestaurantProfile;
use App\Models\Restaurant\SocialLink;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Media\MediaService;
use App\Support\Tenancy\TenantCache;
use App\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * SRS §03 restaurant configuration: profile, contacts, social links, timezone, logo and
 * cover (ADR-0015). Works on the tenant in context; callers authorize (settings.manage for
 * the profile, branding.manage for logo and cover). Every change invalidates the public
 * branding cache after commit.
 */
class RestaurantProfileService
{
    public const PUBLIC_CACHE_KEY = 'branding:public:v1';

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
        private readonly MediaService $media,
        private readonly TenantCache $cache,
    ) {}

    /** The restaurant's profile, created from the restaurant name the first time. */
    public function profile(): RestaurantProfile
    {
        $tenant = $this->context->tenantOrFail('read restaurant profile');

        $profile = RestaurantProfile::query()->first();
        if ($profile !== null) {
            return $profile;
        }

        try {
            $profile = new RestaurantProfile;
            $profile->forceFill(['display_name' => $tenant->name])->save();

            return $profile;
        } catch (UniqueConstraintViolationException) {
            return RestaurantProfile::query()->firstOrFail();
        }
    }

    /** @param  array{display_name: string, description?: ?string, phone?: ?string, email?: ?string, website?: ?string, timezone?: string}  $data */
    public function update(array $data, User $actor): RestaurantProfile
    {
        $tenant = $this->context->tenantOrFail('update restaurant profile');
        $profile = $this->profile();

        return DB::transaction(function () use ($tenant, $profile, $data, $actor): RestaurantProfile {
            $locked = RestaurantProfile::query()->whereKey($profile->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill([
                'display_name' => trim((string) $data['display_name']),
                'description' => self::nullable($data['description'] ?? null),
                'phone' => self::nullable($data['phone'] ?? null),
                'email' => ($e = self::nullable($data['email'] ?? null)) !== null ? mb_strtolower($e) : null,
                'website' => self::nullable($data['website'] ?? null),
            ]);
            $changes = array_keys($locked->getDirty());
            $locked->save();

            if (isset($data['timezone']) && $data['timezone'] !== $tenant->timezone) {
                if (! in_array($data['timezone'], timezone_identifiers_list(), true)) {
                    throw new RestaurantRuleViolation(__('Choose a valid timezone.'), 'timezone');
                }
                Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail()
                    ->forceFill(['timezone' => $data['timezone']])->save();
                $tenant->timezone = $data['timezone'];
                $changes[] = 'timezone';
            }

            $this->audit->record('restaurant.profile_updated', $locked, ['changed' => $changes], actor: $actor);
            $this->forgetPublic();

            return $locked;
        });
    }

    /**
     * Replaces all social links. Empty URLs remove a platform.
     *
     * @param  array<string, ?string>  $links  platform value => URL
     */
    public function saveSocialLinks(array $links, User $actor): void
    {
        $this->context->tenantOrFail('update social links');
        $clean = [];

        foreach ($links as $platform => $url) {
            $platform = SocialPlatform::tryFrom((string) $platform)
                ?? throw new RestaurantRuleViolation(__('Unknown social network.'), 'social');
            $url = trim((string) $url);
            if ($url === '') {
                continue;
            }
            if (mb_strlen($url) > 255 || ! $platform->allows($url)) {
                throw new RestaurantRuleViolation(__('Enter an https link on :platform, for example :example.', ['platform' => $platform->label(), 'example' => $platform->example()]), 'social.'.$platform->value);
            }
            $clean[$platform->value] = $url;
        }

        DB::transaction(function () use ($clean, $actor): void {
            $profile = RestaurantProfile::query()->whereKey($this->profile()->id)->lockForUpdate()->firstOrFail();
            SocialLink::query()->delete();
            $order = 0;
            foreach (SocialPlatform::cases() as $platform) {
                if (isset($clean[$platform->value])) {
                    $link = new SocialLink;
                    $link->forceFill(['platform' => $platform, 'url' => $clean[$platform->value], 'sort_order' => $order++])->save();
                }
            }
            $this->audit->record('restaurant.social_links_updated', $profile, ['platforms' => array_keys($clean)], actor: $actor);
            $this->forgetPublic();
        });
    }

    /** @return array<string, string> platform value => URL */
    public function socialLinks(): array
    {
        return SocialLink::query()->orderBy('sort_order')->get()
            ->mapWithKeys(fn (SocialLink $l): array => [$l->platform->value => $l->url])->all();
    }

    /** Stores a new logo or cover and replaces (and deletes) the previous one. */
    public function replaceImage(MediaPurpose $purpose, UploadedFile $file, User $actor, ?string $altText = null): MediaAsset
    {
        $asset = $this->media->store($file, $purpose, $actor, $altText);

        try {
            $previous = DB::transaction(function () use ($purpose, $asset, $actor): ?int {
                $profile = RestaurantProfile::query()->whereKey($this->profile()->id)->lockForUpdate()->firstOrFail();
                $column = self::column($purpose);
                $previous = $profile->{$column};
                $profile->forceFill([$column => $asset->id])->save();
                $this->audit->record('restaurant.'.$purpose->value.'_changed', $profile, ['media' => $asset->public_id], actor: $actor);
                $this->forgetPublic();

                return $previous;
            });
        } catch (\Throwable $e) {
            $this->media->delete($asset, $actor);

            throw $e;
        }

        if ($previous !== null && ($old = MediaAsset::query()->find($previous)) !== null) {
            $this->media->delete($old, $actor);
        }

        return $asset;
    }

    public function removeImage(MediaPurpose $purpose, User $actor): void
    {
        $previous = DB::transaction(function () use ($purpose, $actor): ?int {
            $profile = RestaurantProfile::query()->whereKey($this->profile()->id)->lockForUpdate()->firstOrFail();
            $column = self::column($purpose);
            $previous = $profile->{$column};
            if ($previous === null) {
                return null;
            }
            $profile->forceFill([$column => null])->save();
            $this->audit->record('restaurant.'.$purpose->value.'_removed', $profile, [], actor: $actor);
            $this->forgetPublic();

            return $previous;
        });

        if ($previous !== null && ($old = MediaAsset::query()->find($previous)) !== null) {
            $this->media->delete($old, $actor);
        }
    }

    /** Invalidates the public branding of the tenant in context after commit. */
    public function forgetPublic(): void
    {
        $keys = [$this->cache->key(self::PUBLIC_CACHE_KEY.':advanced'), $this->cache->key(self::PUBLIC_CACHE_KEY.':basic')];
        DB::afterCommit(function () use ($keys): void {
            foreach ($keys as $key) {
                Cache::forget($key);
            }
        });
    }

    private static function column(MediaPurpose $purpose): string
    {
        return match ($purpose) {
            MediaPurpose::Logo => 'logo_media_id',
            MediaPurpose::Cover => 'cover_media_id',
            default => throw new \InvalidArgumentException('Only the logo and cover are profile images.'),
        };
    }

    private static function nullable(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
