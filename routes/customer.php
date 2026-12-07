<?php

use App\Http\Controllers\Customer\PortalController;
use App\Http\Controllers\Customer\PublicMediaController;
use App\Http\Controllers\Customer\QrScanController;
use Illuminate\Support\Facades\Route;

/*
| Public customer portal (SRS §09.3, ADR-0017). Middleware group "portal": no session, no
| CSRF (there are no forms), queued cookies only (visitor and language), rate limited per
| IP. Restaurants are addressed by their public slug, menus and items by public ids.
| Offers (/r/{restaurant}/offers) arrive with campaigns in Phase 08.
*/

Route::get('/q/{token}', QrScanController::class)->middleware('throttle:qr-scan')->where('token', '[0-9A-Za-z]{1,64}')->name('customer.qr');

Route::middleware('throttle:portal')->prefix('r/{restaurant}')->where(['restaurant' => '[a-z0-9-]{1,50}'])->group(function (): void {
    Route::get('/', [PortalController::class, 'restaurant'])->name('customer.restaurant');
    Route::get('/menu', [PortalController::class, 'menus'])->name('customer.menus');
    Route::get('/menu/{menu}', [PortalController::class, 'menu'])->where('menu', '[0-9A-Za-z]{26}')->name('customer.menu');
    Route::get('/items/{item}', [PortalController::class, 'item'])->where('item', '[0-9A-Za-z]{26}')->name('customer.item');
    Route::get('/media/{media}/{variant?}', PublicMediaController::class)->where(['media' => '[0-9A-Za-z]{26}', 'variant' => 'thumb'])->name('customer.media');
});
