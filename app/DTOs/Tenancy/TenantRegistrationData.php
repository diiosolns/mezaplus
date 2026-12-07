<?php

namespace App\DTOs\Tenancy;

use App\Enums\Tenancy\RegistrationSource;
use App\Models\User;
use App\Support\Tenancy\TenantSlug;

/**
 * Input for TenantRegistrationService::register(). Either an existing owner is given, or
 * new-owner details (name + email; password for self-service, none when the platform
 * creates the account and the owner sets a password from the emailed link). The plan code
 * picks the subscription plan (default billing.default_plan); planIntent is trial or paid.
 */
final readonly class TenantRegistrationData
{
    public function __construct(
        public string $restaurantName,
        public string $slug,
        public string $businessType,
        public string $locale,
        public string $timezone,
        public string $currency,
        public RegistrationSource $source,
        public ?User $existingOwner = null,
        public ?string $ownerName = null,
        public ?string $ownerEmail = null,
        public ?string $ownerPhone = null,
        public ?string $ownerPassword = null,
        public string $planIntent = 'trial',
        public ?string $planCode = null,
    ) {}

    /** True when the subscription starts as a paid period with an invoice (platform choice). */
    public function startsPaid(): bool
    {
        return $this->planIntent === 'paid';
    }

    /** @param  array<string, mixed>  $input  validated input */
    public static function fromInput(array $input, RegistrationSource $source, ?User $existingOwner = null): self
    {
        return new self(
            restaurantName: trim((string) $input['restaurant_name']),
            slug: TenantSlug::normalise((string) $input['slug']),
            businessType: (string) ($input['business_type'] ?? 'restaurant'),
            locale: (string) ($input['locale'] ?? config('restaurant.default_locale', 'en')),
            timezone: (string) config('restaurant.default_timezone', 'Africa/Dar_es_Salaam'),
            currency: (string) config('restaurant.default_currency', 'TZS'),
            source: $source,
            existingOwner: $existingOwner,
            ownerName: isset($input['owner_name']) ? trim((string) $input['owner_name']) : null,
            ownerEmail: isset($input['owner_email']) ? strtolower(trim((string) $input['owner_email'])) : null,
            ownerPhone: ($input['owner_phone'] ?? null) ?: null,
            ownerPassword: ($input['password'] ?? null) ?: null,
            // Only the platform may start a restaurant as paid (ADR-0014 decision 1).
            planIntent: $source === RegistrationSource::Platform && ($input['subscription_start'] ?? null) === 'paid'
                ? 'paid'
                : (string) config('tenancy.registration.default_plan_intent', 'trial'),
            planCode: isset($input['plan']) && $input['plan'] !== '' ? (string) $input['plan'] : null,
        );
    }
}
