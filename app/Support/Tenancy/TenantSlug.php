<?php

namespace App\Support\Tenancy;

use App\Models\Tenancy\Tenant;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Restaurant slug rules (ADR-0012): 3–50 characters, lowercase letters, digits and single
 * hyphens, not starting or ending with a hyphen, not a reserved word, unique.
 */
final class TenantSlug
{
    public static function normalise(string $slug): string
    {
        return strtolower(trim($slug));
    }

    public static function isWellFormed(string $slug): bool
    {
        $length = strlen($slug);

        return $length >= (int) config('tenancy.slug.min')
            && $length <= (int) config('tenancy.slug.max')
            && preg_match((string) config('tenancy.slug.pattern'), $slug) === 1;
    }

    public static function isReserved(string $slug): bool
    {
        return in_array($slug, (array) config('tenancy.slug.reserved'), true);
    }

    public static function isAvailable(string $slug): bool
    {
        return self::isWellFormed($slug)
            && ! self::isReserved($slug)
            && ! Tenant::query()->where('slug', $slug)->exists();
    }

    /** @return list<mixed> */
    public static function rules(): array
    {
        return [
            'required', 'string',
            'min:'.config('tenancy.slug.min'),
            'max:'.config('tenancy.slug.max'),
            'regex:'.config('tenancy.slug.pattern'),
            Rule::notIn((array) config('tenancy.slug.reserved')),
            Rule::unique('tenants', 'slug'),
        ];
    }

    /** Suggest an available slug from a restaurant name (suffixing -2, -3… if taken). */
    public static function suggest(string $name): string
    {
        $max = (int) config('tenancy.slug.max');
        $base = trim(Str::limit(Str::slug($name), $max - 4, ''), '-');

        if (strlen($base) < (int) config('tenancy.slug.min')) {
            $base = trim('restaurant-'.$base, '-');
        }

        $candidate = $base;
        for ($i = 2; ! self::isAvailable($candidate) && $i < 100; $i++) {
            $candidate = $base.'-'.$i;
        }

        return self::isAvailable($candidate) ? $candidate : $base.'-'.strtolower(Str::random(4));
    }
}
