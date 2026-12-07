<?php

namespace App\Enums\Qr;

/**
 * The only device information MezaPlus keeps about anonymous visitors (ADR-0017): a coarse
 * class derived from the user agent, which itself is never stored. Bots are not tracked.
 */
enum DeviceType: string
{
    case Mobile = 'mobile';
    case Tablet = 'tablet';
    case Desktop = 'desktop';
    case Bot = 'bot';

    public static function fromUserAgent(?string $userAgent): self
    {
        $ua = strtolower((string) $userAgent);

        if ($ua === '' || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|curl|wget|python|headless|lighthouse/', $ua)) {
            return self::Bot;
        }

        if (preg_match('/ipad|tablet|kindle|silk|playbook|(android(?!.*mobile))/', $ua)) {
            return self::Tablet;
        }

        if (preg_match('/mobi|iphone|ipod|android|blackberry|opera mini|iemobile|kaios/', $ua)) {
            return self::Mobile;
        }

        return self::Desktop;
    }

    public function label(): string
    {
        return match ($this) {
            self::Mobile => __('Mobile'),
            self::Tablet => __('Tablet'),
            self::Desktop => __('Desktop'),
            self::Bot => __('Bot'),
        };
    }
}
