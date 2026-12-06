<?php

namespace App\DTOs\Platform;

/**
 * Public MezaPlus contact details shown on the marketing site.
 */
final readonly class ContactDetails
{
    public function __construct(
        public string $phone,
        public string $email,
    ) {}

    /** Digits only, for tel: and WhatsApp links (e.g. 255752194092). */
    public function phoneDigits(): string
    {
        return preg_replace('/\D+/', '', $this->phone) ?? '';
    }

    /** Human-readable form, e.g. "+255 752 194 092" for Tanzanian numbers. */
    public function phoneDisplay(): string
    {
        $digits = $this->phoneDigits();

        if (preg_match('/^255(\d{3})(\d{3})(\d{3})$/', $digits, $m) === 1) {
            return "+255 {$m[1]} {$m[2]} {$m[3]}";
        }

        return $this->phone;
    }

    public function whatsappUrl(): string
    {
        return 'https://wa.me/'.$this->phoneDigits();
    }
}
