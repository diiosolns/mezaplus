<?php

namespace App\Enums\Customer;

/**
 * SRS §06 consent (ADR-0019 §7): "service" is the agreement to the privacy notice needed to
 * have an account; "marketing" is separate, optional and can be withdrawn at any time
 * without losing the account.
 */
enum ConsentType: string
{
    case Service = 'service';
    case Marketing = 'marketing';

    public function label(): string
    {
        return match ($this) {
            self::Service => __('Privacy notice (needed for an account)'),
            self::Marketing => __('Personal offers'),
        };
    }
}
