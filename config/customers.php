<?php

/*
| Customer identity, verification, consent and verified visits (SRS §06, ADR-0019).
*/

return [
    // Country code added to local phone numbers (0712 345 678 → +255712345678).
    'default_country_code' => '255',

    // Version of the customer privacy notice; recorded with every consent (ADR-0019 §7).
    // Raise it when the notice changes: new consents record the new version.
    'policy_version' => env('CUSTOMER_POLICY_VERSION', '2026-12'),

    'verification' => [
        // One-time code: digits, lifetime, wrong tries allowed per code (ADR-0019 §2).
        'code_length' => 6,
        'code_minutes' => 10,
        'max_attempts' => 5,
        // A new code for the same address only after this many seconds, and at most
        // `per_destination` codes per address in `per_destination_minutes`.
        'resend_seconds' => 60,
        'per_destination' => 3,
        'per_destination_minutes' => 10,
        // Code requests and confirmations per IP address per hour (rate limiters).
        'requests_per_ip_per_hour' => (int) env('CUSTOMER_VERIFY_REQUESTS_PER_HOUR', 10),
        'confirms_per_ip_per_hour' => (int) env('CUSTOMER_VERIFY_CONFIRMS_PER_HOUR', 20),
        // Challenges are removed this long after they expire (CleanupExpiredVerificationCodesJob).
        'keep_hours' => 24,
    ],

    // Delivery channels. Email works only with a real mailer (never "log" or "array", which
    // would write or keep the code); SMS only with an approved provider (ADR-0019 §1).
    'channels' => [
        'email' => [
            'enabled' => (bool) env('CUSTOMER_EMAIL_VERIFICATION', true),
            'unsafe_mailers' => ['log', 'array'],
        ],
        'sms' => [
            // "none" (default): phone verification is not offered. No provider is integrated
            // until the owner approves one (SRS outstanding decision).
            'driver' => env('CUSTOMER_SMS_DRIVER', 'none'),
        ],
    ],

    'session' => [
        'cookie' => 'mezaplus_customer',
        'idle_days' => 30,
        'absolute_days' => 90,
    ],

    // HttpOnly cookies of the sign-in flow: the pending challenge and the form nonce.
    'challenge_cookie' => 'mezaplus_verify',
    'form_cookie' => 'mezaplus_form',
    'form_token_minutes' => 30,

    // Rotating code a customer shows at the till so staff can record a visit (ADR-0019 §11).
    'visit_code' => [
        'length' => 6,
        'minutes' => 10,
    ],

    'visits' => [
        // How long after a visit an owner or manager may reverse it.
        'reversal_days' => 7,
    ],

    // Identity-based offers (ADR-0019 §14).
    'offers' => [
        'welcome_days' => 30,
        'birthday_window_days' => 7,
        'birthday_min_age_days' => 30,
    ],

    // Retention (ADR-0019 §8): customers without activity for this many months are erased by
    // EraseInactiveCustomersJob (null = never); notification logs are kept this many days.
    'retention' => [
        'inactive_months' => env('CUSTOMER_RETENTION_MONTHS', 24),
        'notification_log_days' => 90,
    ],
];
