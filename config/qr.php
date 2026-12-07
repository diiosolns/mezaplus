<?php

/*
| QR codes and the public customer portal (Phase 07, ADR-0017). Fixed application settings;
| change them only with an owner decision.
*/
return [
    // Visitor cookie: random value, HttpOnly, SameSite=Lax, Secure on HTTPS. Never set when the
    // browser sends Do Not Track (DNT: 1) or Global Privacy Control (Sec-GPC: 1).
    'visitor_cookie' => 'mezaplus_visitor',
    'visitor_days' => 90,
    // A visit starts with a new visitor or after this many idle minutes.
    'visit_idle_minutes' => 30,

    // Requests per minute per IP address.
    'rate_limits' => [
        'scan' => 60,
        'public' => 120,
    ],

    // Public images: lightweight variant width (generated on first request, then kept).
    'thumbnail_width' => 480,
    'image_cache_seconds' => 604800,

    // Language cookie for the public pages (the portal has no session).
    'locale_cookie' => 'mezaplus_lang',
];
