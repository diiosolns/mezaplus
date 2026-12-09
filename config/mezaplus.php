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
    | Legacy platform owner allow-list (ADR-0005, superseded by ADR-0010). It is NOT
    | an access check any more: platform access comes from platform roles. It is read
    | only by `php artisan mezaplus:platform:bootstrap-owners`, a one-off upgrade step
    | that grants the Owner role to these existing users. Comma separated.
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

        // Content-Security-Policy (ADR-0022 §4). Staff and platform pages: 'enforce' (default,
        // after a clean browser pass in Phase 12) or 'report' (browsers only report what
        // would be blocked, to /csp-report). Use 'report' first after adding new front-end code.
        'csp' => (bool) env('MEZAPLUS_CSP', true),
        'csp_staff_mode' => env('MEZAPLUS_CSP_STAFF_MODE', 'enforce'),

        // Proxies whose X-Forwarded-* headers are trusted (ADR-0022 §4): empty = none, a
        // comma-separated list of IP addresses or ranges, or * behind a host's own proxy.
        'trusted_proxies' => env('TRUSTED_PROXIES', ''),

        // Two-step sign-in (ADR-0022 §1): optional for restaurant staff, required for anyone
        // with platform access. Turning this off is for local development only.
        'two_factor_required_for_platform' => (bool) env('MEZAPLUS_TWO_FACTOR_REQUIRED_FOR_PLATFORM', true),
    ],
];
