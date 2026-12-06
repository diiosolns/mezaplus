<?php

namespace App\Support;

final class Locales
{
    /** @return array<string, string> */
    public static function supported(): array
    {
        return (array) config('mezaplus.supported_locales', ['en' => 'English']);
    }

    public static function isSupported(?string $locale): bool
    {
        return $locale !== null && array_key_exists($locale, self::supported());
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::supported());
    }
}
