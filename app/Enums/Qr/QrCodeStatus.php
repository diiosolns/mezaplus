<?php

namespace App\Enums\Qr;

/** SRS §07.5 qr_codes.status. Codes are never deleted; inactive codes free a plan place (ADR-0017). */
enum QrCodeStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Inactive => __('Inactive'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Active => 'bg-green-lt',
            self::Inactive => 'bg-secondary-lt',
        };
    }
}
