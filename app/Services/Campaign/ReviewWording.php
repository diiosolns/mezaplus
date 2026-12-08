<?php

namespace App\Services\Campaign;

/**
 * SRS §05 and ADR-0018 §15: rewards must never depend on reviews or ratings (including Google
 * reviews). Offers whose customer-facing text asks for one are refused. English and Swahili.
 */
final class ReviewWording
{
    private const PATTERN = '/\b(reviews?|rating|ratings|rate\s+us|stars?|google|tripadvisor|maoni|tathmini|nyota|kadirio|tupe\s+alama)\b/iu';

    public static function found(?string ...$texts): ?string
    {
        foreach ($texts as $text) {
            if ($text !== null && preg_match(self::PATTERN, $text, $m) === 1) {
                return $m[1];
            }
        }

        return null;
    }
}
