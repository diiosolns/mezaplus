<?php

/*
| Digital menu rules (SRS §04, §07.4; ADR-0016). The menu is for browsing only: MezaPlus
| has no ordering, cart or checkout, so modifier selections are information for customers.
*/

return [
    // Category depth: category and subcategory.
    'max_category_depth' => 2,

    // Schedule windows per day (local time in tenants.timezone; end <= start runs past midnight).
    'max_schedule_periods' => 3,

    'max_images_per_item' => 4,
    'max_variants_per_item' => 10,
    'max_options_per_group' => 20,
    'max_description_length' => 1000,
    'max_preparation_minutes' => 240,

    // Highest single price accepted (TZS); guards against typing errors and DECIMAL overflow.
    'max_price' => '100000000.00',

    // Longest a cached public menu lives; it also expires at the next schedule boundary.
    'cache_ttl_seconds' => 86400,

    // Every restaurant starts with these dietary tags (English names; Swahili in lang/sw.json).
    'default_dietary_tags' => [
        'vegetarian' => 'Vegetarian',
        'vegan' => 'Vegan',
        'halal' => 'Halal',
        'gluten_free' => 'Gluten-free',
        'spicy' => 'Spicy',
    ],

    // The shared allergen list (14 major allergens), seeded by MenuReferenceSeeder.
    'allergens' => [
        'gluten' => 'Cereals containing gluten',
        'crustaceans' => 'Crustaceans',
        'eggs' => 'Eggs',
        'fish' => 'Fish',
        'peanuts' => 'Peanuts',
        'soybeans' => 'Soybeans',
        'milk' => 'Milk',
        'tree_nuts' => 'Tree nuts',
        'celery' => 'Celery',
        'mustard' => 'Mustard',
        'sesame' => 'Sesame seeds',
        'sulphites' => 'Sulphites',
        'lupin' => 'Lupin',
        'molluscs' => 'Molluscs',
    ],
];
