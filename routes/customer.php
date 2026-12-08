<?php

use App\Http\Controllers\Customer\OfferController;
use App\Http\Controllers\Customer\PortalController;
use App\Http\Controllers\Customer\PublicMediaController;
use App\Http\Controllers\Customer\QrScanController;
use Illuminate\Support\Facades\Route;

/*
| Public customer portal (SRS §09.3, ADR-0017, ADR-0018). Middleware group "portal": no
| session, no CSRF middleware, queued cookies only (visitor, language, claim nonce, vouchers),
| rate limited per IP. Restaurants are addressed by their public slug, menus, items, offers
| and vouchers by public ids. The offer claim is the only POST: it carries its own signed,
| single-use token bound to a nonce cookie and is checked for a same-site Origin
| (OfferController), with its own stricter rate limit.
*/

Route::get('/q/{token}', QrScanController::class)->middleware('throttle:qr-scan')->where('token', '[0-9A-Za-z]{1,64}')->name('customer.qr');

Route::middleware('throttle:portal')->prefix('r/{restaurant}')->where(['restaurant' => '[a-z0-9-]{1,50}'])->group(function (): void {
    Route::get('/', [PortalController::class, 'restaurant'])->name('customer.restaurant');
    Route::get('/menu', [PortalController::class, 'menus'])->name('customer.menus');
    Route::get('/menu/{menu}', [PortalController::class, 'menu'])->where('menu', '[0-9A-Za-z]{26}')->name('customer.menu');
    Route::get('/items/{item}', [PortalController::class, 'item'])->where('item', '[0-9A-Za-z]{26}')->name('customer.item');
    Route::get('/offers', [OfferController::class, 'index'])->name('customer.offers');
    Route::get('/offers/{campaign}', [OfferController::class, 'show'])->where('campaign', '[0-9A-Za-z]{26}')->name('customer.offers.show');
    Route::post('/offers/{campaign}/claim', [OfferController::class, 'claim'])->middleware('throttle:offer-claim')->where('campaign', '[0-9A-Za-z]{26}')->name('customer.offers.claim');
    Route::get('/voucher/{voucher}', [OfferController::class, 'voucher'])->where('voucher', '[0-9A-Za-z]{26}')->name('customer.voucher');
    Route::get('/vouchers', [OfferController::class, 'vouchers'])->name('customer.vouchers');
    Route::get('/media/{media}/{variant?}', PublicMediaController::class)->where(['media' => '[0-9A-Za-z]{26}', 'variant' => 'thumb'])->name('customer.media');
});
