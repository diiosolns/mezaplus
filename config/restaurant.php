<?php

/*
|--------------------------------------------------------------------------
| Restaurant (tenant) defaults — SRS §13 custom configuration
|--------------------------------------------------------------------------
|
| Defaults applied to new restaurants from Phase 02 onwards. Each tenant may
| later override timezone, currency and locale on its own record.
|
*/

return [
    'default_currency' => env('RESTAURANT_DEFAULT_CURRENCY', 'TZS'),
    'default_timezone' => env('RESTAURANT_DEFAULT_TIMEZONE', 'Africa/Dar_es_Salaam'),
    'default_locale' => env('RESTAURANT_DEFAULT_LOCALE', 'en'),
];
