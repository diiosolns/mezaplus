<?php

namespace App\Models\Concerns;

/**
 * Small names (sizes, modifier groups and options, a restaurant's own dietary tags) keep
 * their other-language name in a JSON `translations` column: {"sw": "Kubwa"} (ADR-0016).
 * The base `name` is in the restaurant's default language and is the fallback.
 */
trait HasTranslatedName
{
    public function translatedName(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $translated = trim((string) (($this->translations ?? [])[$locale] ?? ''));

        return $translated !== '' ? $translated : $this->name;
    }
}
