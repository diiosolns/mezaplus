<?php

namespace App\Services\Menu;

use App\Exceptions\Menu\MenuRuleViolation;
use App\Support\Locales;
use App\Support\Money;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Shared normalisation for menu input (ADR-0016): names, descriptions, prices (DECIMAL(18,2)
 * strings, never floats), translations and unique slugs. Throws MenuRuleViolation with the
 * form field so controllers and Livewire can show the message in place.
 */
final class MenuInput
{
    public static function name(mixed $value, string $field, int $max): string
    {
        $name = preg_replace('/\s+/u', ' ', trim((string) $value));
        if ($name === '' || $name === null || mb_strlen($name) > $max) {
            throw new MenuRuleViolation(__('Enter a name of up to :max characters.', ['max' => $max]), $field);
        }

        return $name;
    }

    public static function description(mixed $value, string $field): ?string
    {
        $text = trim(str_replace("\r\n", "\n", (string) $value));
        if (mb_strlen($text) > (int) config('menu.max_description_length', 1000)) {
            throw new MenuRuleViolation(__('Keep the description under :max characters.', ['max' => config('menu.max_description_length', 1000)]), $field);
        }

        return $text === '' ? null : $text;
    }

    /** "15000", "15,000", "15000.5" → "15000.50"; negative, over the maximum or more than 2 decimals are refused. */
    public static function price(mixed $value, string $field): string
    {
        $raw = str_replace([',', ' '], '', trim((string) $value));
        if (preg_match('/^\d{1,12}(?:\.\d{1,2})?$/', $raw) !== 1) {
            throw new MenuRuleViolation(__('Enter a price such as 15000 or 4500.50.'), $field);
        }
        [$whole, $cents] = array_pad(explode('.', $raw), 2, '');
        $price = ((string) (int) $whole).'.'.str_pad($cents, 2, '0');

        if (Money::toCents($price) > Money::toCents((string) config('menu.max_price', '100000000.00'))) {
            throw new MenuRuleViolation(__('That price is too high.'), $field);
        }

        return $price;
    }

    public static function nullablePrice(mixed $value, string $field): ?string
    {
        return trim((string) $value) === '' ? null : self::price($value, $field);
    }

    /**
     * Translations into the restaurant's other languages; the base language is stored on the
     * record itself. Empty names drop that language.
     *
     * @param  array<string, array{name?: ?string, description?: ?string}>|null  $input
     * @return array<string, array{name: string, description: ?string}>
     */
    public static function translations(?array $input, string $baseLocale, int $maxName, bool $withDescription = true): array
    {
        $clean = [];
        foreach ((array) $input as $locale => $values) {
            if (! Locales::isSupported((string) $locale) || $locale === $baseLocale) {
                continue;
            }
            $name = trim((string) ($values['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $clean[(string) $locale] = [
                'name' => self::name($name, "translations.$locale.name", $maxName),
                'description' => $withDescription ? self::description($values['description'] ?? null, "translations.$locale.description") : null,
            ];
        }

        return $clean;
    }

    /**
     * Other-language names for small records (sizes, modifiers, tags) as {"sw": "…"}.
     *
     * @param  array<string, ?string>|null  $input
     * @return array<string, string>|null
     */
    public static function nameTranslations(?array $input, string $baseLocale, string $field, int $max): ?array
    {
        $clean = [];
        foreach ((array) $input as $locale => $name) {
            $name = trim((string) $name);
            if ($name !== '' && Locales::isSupported((string) $locale) && $locale !== $baseLocale) {
                $clean[(string) $locale] = self::name($name, "$field.$locale", $max);
            }
        }

        return $clean === [] ? null : $clean;
    }

    /**
     * A slug from $name that $taken() does not report as used ("pilau", "pilau-2", …).
     *
     * @param  Closure(string): bool  $taken
     */
    public static function uniqueSlug(string $name, int $max, Closure $taken, string $fallback): string
    {
        $base = Str::limit(Str::slug($name), $max - 4, '') ?: $fallback;
        $base = rtrim($base, '-');
        $slug = $base;
        for ($n = 2; $taken($slug); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }

    /**
     * Replaces the translation rows of one record.
     *
     * @param  class-string<Model>  $model
     * @param  array<string, array{name: string, description: ?string}>  $translations
     */
    public static function syncTranslations(string $model, string $foreignKey, int $ownerId, array $translations): void
    {
        $model::query()->where($foreignKey, $ownerId)->whereNotIn('locale', array_keys($translations) ?: [''])->delete();
        foreach ($translations as $locale => $values) {
            $row = $model::query()->where($foreignKey, $ownerId)->where('locale', $locale)->first() ?? new $model;
            $row->forceFill([$foreignKey => $ownerId, 'locale' => $locale, 'name' => $values['name'], 'description' => $values['description']])->save();
        }
    }
}
