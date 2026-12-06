<?php

namespace App\DTOs\Platform;

use App\Enums\ContactInquiryType;

final readonly class ContactInquiryData
{
    public function __construct(
        public ContactInquiryType $type,
        public string $name,
        public string $email,
        public ?string $phone,
        public ?string $businessName,
        public string $message,
        public string $locale,
    ) {}

    /** @param  array{name: string, email: string, phone?: ?string, business_name?: ?string, message: string}  $validated */
    public static function fromValidated(ContactInquiryType $type, array $validated, string $locale): self
    {
        return new self(
            type: $type,
            name: trim($validated['name']),
            email: strtolower(trim($validated['email'])),
            phone: self::blankToNull($validated['phone'] ?? null),
            businessName: self::blankToNull($validated['business_name'] ?? null),
            message: trim($validated['message']),
            locale: $locale,
        );
    }

    private static function blankToNull(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
