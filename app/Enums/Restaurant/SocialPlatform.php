<?php

namespace App\Enums\Restaurant;

/** Allowed social links (ADR-0015): https URLs on the platform's own hosts only. */
enum SocialPlatform: string
{
    case Facebook = 'facebook';
    case Instagram = 'instagram';
    case TikTok = 'tiktok';
    case X = 'x';
    case YouTube = 'youtube';
    case WhatsApp = 'whatsapp';

    public function label(): string
    {
        return match ($this) {
            self::Facebook => 'Facebook',
            self::Instagram => 'Instagram',
            self::TikTok => 'TikTok',
            self::X => 'X (Twitter)',
            self::YouTube => 'YouTube',
            self::WhatsApp => 'WhatsApp',
        };
    }

    /** @return list<string> hosts a link may use (exact match, or a subdomain of these) */
    public function hosts(): array
    {
        return match ($this) {
            self::Facebook => ['facebook.com', 'fb.com', 'fb.me'],
            self::Instagram => ['instagram.com'],
            self::TikTok => ['tiktok.com'],
            self::X => ['x.com', 'twitter.com'],
            self::YouTube => ['youtube.com', 'youtu.be'],
            self::WhatsApp => ['wa.me', 'whatsapp.com'],
        };
    }

    public function example(): string
    {
        return match ($this) {
            self::Facebook => 'https://facebook.com/yourpage',
            self::Instagram => 'https://instagram.com/yourname',
            self::TikTok => 'https://tiktok.com/@yourname',
            self::X => 'https://x.com/yourname',
            self::YouTube => 'https://youtube.com/@yourchannel',
            self::WhatsApp => 'https://wa.me/255700000000',
        };
    }

    public function allows(string $url): bool
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return false;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));

        foreach ($this->hosts() as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }
}
