<?php

/*
| Restaurant image uploads (SRS §12 uploads, ADR-0015). Every upload is checked by its
| real content (not the file name or browser type), size-limited, decoded and re-encoded
| as WebP with GD (which also drops EXIF/GPS and any embedded payload), and stored on a
| private disk under tenants/{tenant public id}/media/. Files are only served through
| the authorised media route; nothing uploaded is ever executed or served directly.
*/

return [
    // Private disk (storage/app/private by default). Never point this at the public disk.
    'disk' => env('MEDIA_DISK', 'local'),

    // Largest accepted upload, in kilobytes.
    'max_upload_kb' => (int) env('MEDIA_MAX_UPLOAD_KB', 5120),

    // Decompression-bomb guard, checked from the header before decoding.
    'max_input_side' => 6000,
    'max_input_pixels' => 24_000_000,

    // Accepted input types (by content). SVG and GIF are refused.
    'accepted_mimes' => ['image/jpeg', 'image/png', 'image/webp'],

    // Output quality for WebP (0-100).
    'quality' => 82,

    // Per purpose: minimum input size and the box the stored image is resized to fit.
    'purposes' => [
        'logo' => ['min_width' => 128, 'min_height' => 128, 'max_width' => 512, 'max_height' => 512],
        'cover' => ['min_width' => 800, 'min_height' => 300, 'max_width' => 1920, 'max_height' => 1080],
        // Phase 06 (ADR-0016): menu item photos (up to 4 per item) and one image per category.
        'menu_item' => ['min_width' => 400, 'min_height' => 300, 'max_width' => 1200, 'max_height' => 1200],
        'category' => ['min_width' => 400, 'min_height' => 300, 'max_width' => 1200, 'max_height' => 1200],
        // Phase 08 (ADR-0018): one banner per offer, shown on the public offer pages.
        'campaign_banner' => ['min_width' => 800, 'min_height' => 300, 'max_width' => 1600, 'max_height' => 900],
        'loyalty_reward' => ['min_width' => 400, 'min_height' => 300, 'max_width' => 1200, 'max_height' => 900],
    ],
];
