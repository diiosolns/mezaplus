<?php

namespace App\Services\Restaurant;

use App\DTOs\Restaurant\PublicBranding;
use App\Enums\Restaurant\BrandFont;
use App\Enums\Restaurant\BrandLayout;
use App\Enums\Restaurant\BrandTheme;
use App\Exceptions\Restaurant\RestaurantRuleViolation;
use App\Models\Media\MediaAsset;
use App\Models\Restaurant\RestaurantBranding;
use App\Models\Restaurant\SocialLink;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Billing\FeatureAccessService;
use App\Support\Tenancy\TenantCache;
use App\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * SRS §03 branding: colours, theme, layout and font (ADR-0015). All values are allowlisted
 * (#RRGGBB colours, enum theme/layout/font). The primary colour and theme are available on
 * every plan; the secondary colour, layout and font need branding.advanced. After a
 * downgrade saved advanced values are kept but publicFor() uses the defaults.
 */
class BrandingService
{
    public const FEATURE = 'branding.advanced';

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
        private readonly FeatureAccessService $features,
        private readonly RestaurantProfileService $profiles,
        private readonly TenantCache $cache,
    ) {}

    public function branding(): RestaurantBranding
    {
        $this->context->tenantOrFail('read branding');

        $branding = RestaurantBranding::query()->first();
        if ($branding !== null) {
            return $branding;
        }

        try {
            $branding = new RestaurantBranding;
            $branding->save();

            return $branding->refresh();
        } catch (UniqueConstraintViolationException) {
            return RestaurantBranding::query()->firstOrFail();
        }
    }

    public function advancedEnabled(): bool
    {
        return $this->features->enabled($this->context->tenantOrFail('check branding feature'), self::FEATURE);
    }

    /** @param  array{primary_color: string, secondary_color?: ?string, theme: string, layout?: ?string, font?: ?string}  $data */
    public function update(array $data, User $actor): RestaurantBranding
    {
        $primary = self::color((string) $data['primary_color'], 'primary_color');
        $secondary = ($s = trim((string) ($data['secondary_color'] ?? ''))) === '' ? null : self::color($s, 'secondary_color');
        $theme = BrandTheme::tryFrom((string) $data['theme']) ?? throw new RestaurantRuleViolation(__('Choose a theme from the list.'), 'theme');
        $layout = BrandLayout::tryFrom((string) ($data['layout'] ?? BrandLayout::List->value)) ?? throw new RestaurantRuleViolation(__('Choose a layout from the list.'), 'layout');
        $font = BrandFont::tryFrom((string) ($data['font'] ?? BrandFont::System->value)) ?? throw new RestaurantRuleViolation(__('Choose a font from the list.'), 'font');

        return DB::transaction(function () use ($primary, $secondary, $theme, $layout, $font, $actor): RestaurantBranding {
            $locked = RestaurantBranding::query()->whereKey($this->branding()->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill(['primary_color' => $primary, 'theme' => $theme]);

            $advanced = ['secondary_color' => $secondary, 'layout' => $layout, 'font' => $font];
            if ($this->advancedEnabled()) {
                $locked->forceFill($advanced);
            } elseif ($secondary !== $locked->secondary_color || $layout !== $locked->layout || $font !== $locked->font) {
                throw new RestaurantRuleViolation(__('The secondary colour, layout and font are part of advanced branding. Upgrade your plan to change them.'), 'layout');
            }

            $changes = array_keys($locked->getDirty());
            $locked->save();
            $this->audit->record('restaurant.branding_updated', $locked, ['changed' => $changes], actor: $actor);
            $this->profiles->forgetPublic();

            return $locked;
        });
    }

    /**
     * Public branding of the tenant in context, cached until the next change. The key holds
     * the plan's advanced flag, so a plan change takes effect at once.
     */
    public function publicBranding(): PublicBranding
    {
        $this->context->tenantOrFail('read public branding');
        $advanced = $this->advancedEnabled();

        return PublicBranding::fromArray($this->cache->remember(
            RestaurantProfileService::PUBLIC_CACHE_KEY.($advanced ? ':advanced' : ':basic'),
            now()->addDay(),
            fn (): array => $this->build(advanced: $advanced)->toArray(),
        ));
    }

    /** Builds without the cache (used by the live preview and the cache). */
    public function build(?RestaurantBranding $draft = null, ?bool $advanced = null): PublicBranding
    {
        $profile = $this->profiles->profile();
        $branding = $draft ?? $this->branding();
        $advanced ??= $this->advancedEnabled();
        $images = MediaAsset::query()->whereIn('id', array_filter([$profile->logo_media_id, $profile->cover_media_id]))->get()->keyBy('id');
        $image = fn (?int $id): ?array => $id !== null && ($m = $images->get($id)) !== null
            ? ['public_id' => $m->public_id, 'width' => $m->width, 'height' => $m->height, 'alt' => $m->alt_text]
            : null;

        $font = $advanced ? $branding->font : BrandFont::System;

        return new PublicBranding(
            displayName: $profile->display_name,
            description: $profile->description,
            logo: $image($profile->logo_media_id),
            cover: $image($profile->cover_media_id),
            primaryColor: $branding->primary_color,
            onPrimaryColor: self::textOn($branding->primary_color),
            secondaryColor: $advanced && $branding->secondary_color !== null ? $branding->secondary_color : $branding->primary_color,
            theme: $branding->theme->value,
            layout: ($advanced ? $branding->layout : BrandLayout::List)->value,
            font: $font->value,
            fontStack: $font->stack(),
            phone: $profile->phone,
            email: $profile->email,
            website: $profile->website,
            socialLinks: SocialLink::query()->orderBy('sort_order')->get()
                ->map(fn (SocialLink $l): array => ['platform' => $l->platform->value, 'label' => $l->platform->label(), 'url' => $l->url])->all(),
            advanced: $advanced,
        );
    }

    /** "#abc" / "#AABBCC" → "#aabbcc"; anything else is refused. */
    public static function color(string $value, string $field): string
    {
        $value = strtolower(trim($value));
        if (preg_match('/^#([0-9a-f]{3})$/', $value, $m) === 1) {
            $value = '#'.$m[1][0].$m[1][0].$m[1][1].$m[1][1].$m[1][2].$m[1][2];
        }
        if (preg_match('/^#[0-9a-f]{6}$/', $value) !== 1) {
            throw new RestaurantRuleViolation(__('Enter a colour as #RRGGBB.'), $field);
        }

        return $value;
    }

    /** Black or white, whichever contrasts more with the background (WCAG luminance). */
    public static function textOn(string $hex): string
    {
        $luminance = self::luminance($hex);

        return (1.05 / ($luminance + 0.05)) >= (($luminance + 0.05) / 0.05) ? '#ffffff' : '#000000';
    }

    public static function contrast(string $a, string $b): float
    {
        [$l1, $l2] = [self::luminance($a), self::luminance($b)];

        return round((max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05), 2);
    }

    private static function luminance(string $hex): float
    {
        $channels = array_map(function (string $pair): float {
            $c = hexdec($pair) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
