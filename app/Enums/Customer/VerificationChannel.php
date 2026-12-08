<?php

namespace App\Enums\Customer;

/** How a verification code is delivered (ADR-0019 §1–2). */
enum VerificationChannel: string
{
    case Email = 'email';
    case Sms = 'sms';

    public function label(): string
    {
        return match ($this) {
            self::Email => __('Email'),
            self::Sms => __('Phone (SMS)'),
        };
    }
}
