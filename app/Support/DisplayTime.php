<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Converts stored UTC timestamps to the display timezone (default Africa/Dar_es_Salaam).
 * Storage is never changed; only presentation.
 */
final class DisplayTime
{
    public static function timezone(): string
    {
        return (string) config('mezaplus.display_timezone', 'Africa/Dar_es_Salaam');
    }

    public static function convert(?CarbonInterface $value): ?CarbonInterface
    {
        return $value?->copy()->setTimezone(self::timezone());
    }

    public static function format(?CarbonInterface $value, string $format = 'd M Y, H:i'): string
    {
        $local = self::convert($value);

        return $local === null ? '' : Carbon::instance($local)->locale(app()->getLocale())->translatedFormat($format);
    }
}
