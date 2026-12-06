<?php

/*
|--------------------------------------------------------------------------
| MezaPlus platform configuration
|--------------------------------------------------------------------------
|
| Platform-wide behaviour that is not specific to a restaurant. Storage is
| always UTC (config/app.php timezone); display_timezone is used only when
| presenting dates to people.
|
*/

return [

    'supported_locales' => [
        'en' => 'English',
        'sw' => 'Kiswahili',
    ],

    'display_timezone' => env('MEZAPLUS_DISPLAY_TIMEZONE', 'Africa/Dar_es_Salaam'),

    'themes' => ['light', 'dark', 'auto'],

    /*
    | Interim platform owner allow-list (ADR-0005). Verified, active users whose
    | email is listed here may open the platform area. Superseded by platform
    | roles in Phase 03. Comma separated, case-insensitive.
    */
    'platform_owner_emails' => array_values(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('MEZAPLUS_PLATFORM_OWNER_EMAILS', '')),
    ))),

    /*
    | Default public contact details. Seeded into platform_settings once; after
    | that the platform owner edits them in /platform/settings or with
    | `php artisan mezaplus:platform:contact`.
    */
    'contact_defaults' => [
        'phone' => env('MEZAPLUS_CONTACT_PHONE', '+255752194092'),
        'email' => env('MEZAPLUS_CONTACT_EMAIL', 'support@mezaplus.nizybit.pw'),
    ],

    'passwords' => [
        // Check new passwords against the Have I Been Pwned range API (k-anonymity).
        // Off by default because it needs outbound HTTPS from the host.
        'check_compromised' => (bool) env('MEZAPLUS_PASSWORD_CHECK_COMPROMISED', false),
    ],

    'security' => [
        'hsts' => (bool) env('MEZAPLUS_HSTS', false),
    ],
];
