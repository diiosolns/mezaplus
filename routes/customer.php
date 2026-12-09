<?php

use App\Http\Controllers\CspReportController;
use App\Http\Controllers\Customer\AccountController;
use App\Http\Controllers\Customer\FeedbackController;
use App\Http\Controllers\Customer\LoyaltyController;
use App\Http\Controllers\Customer\OfferController;
use App\Http\Controllers\Customer\PortalController;
use App\Http\Controllers\Customer\PublicMediaController;
use App\Http\Controllers\Customer\QrScanController;
use Illuminate\Support\Facades\Route;

/*
| Public customer portal (SRS §09.3, ADR-0017, ADR-0018, ADR-0019). Middleware group
| "portal": no Laravel session, no CSRF middleware, queued cookies only (visitor, language,
| claim and form nonces, vouchers, pending verification, customer session), rate limited per
| IP. Restaurants are addressed by their public slug, menus, items, offers and vouchers by
| public ids. ResolveCustomerSession finds the signed-in customer of this restaurant.
| Every POST carries its own signed, single-use token bound to a nonce cookie and is checked
| for a same-site Origin (OfferController, AccountController), with stricter rate limits.
*/

// Content-Security-Policy violation reports (ADR-0022 §4): posted by browsers without a
// token; this group has no session or CSRF. Throttled; logged as a short, redacted summary.
Route::post('/csp-report', CspReportController::class)->middleware('throttle:csp-report')->name('csp-report');

Route::get('/q/{token}', QrScanController::class)->middleware('throttle:qr-scan')->where('token', '[0-9A-Za-z]{1,64}')->name('customer.qr');

Route::middleware(['throttle:portal', 'customer.session'])->prefix('r/{restaurant}')->where(['restaurant' => '[a-z0-9-]{1,50}'])->group(function (): void {
    Route::get('/', [PortalController::class, 'restaurant'])->name('customer.restaurant');
    Route::get('/menu', [PortalController::class, 'menus'])->name('customer.menus');
    Route::get('/menu/{menu}', [PortalController::class, 'menu'])->where('menu', '[0-9A-Za-z]{26}')->name('customer.menu');
    Route::get('/items/{item}', [PortalController::class, 'item'])->where('item', '[0-9A-Za-z]{26}')->name('customer.item');
    Route::get('/offers', [OfferController::class, 'index'])->name('customer.offers');
    Route::get('/offers/{campaign}', [OfferController::class, 'show'])->where('campaign', '[0-9A-Za-z]{26}')->name('customer.offers.show');
    Route::post('/offers/{campaign}/claim', [OfferController::class, 'claim'])->middleware('throttle:offer-claim')->where('campaign', '[0-9A-Za-z]{26}')->name('customer.offers.claim');
    Route::get('/voucher/{voucher}', [OfferController::class, 'voucher'])->where('voucher', '[0-9A-Za-z]{26}')->name('customer.voucher');
    Route::get('/vouchers', [OfferController::class, 'vouchers'])->name('customer.vouchers');
    Route::get('/account', [AccountController::class, 'show'])->name('customer.account');
    Route::post('/customer/verify/request', [AccountController::class, 'requestCode'])->middleware('throttle:customer-verify-request')->name('customer.verify.request');
    Route::get('/customer/verify', [AccountController::class, 'verify'])->name('customer.verify');
    Route::post('/customer/verify/confirm', [AccountController::class, 'confirm'])->middleware('throttle:customer-verify-confirm')->name('customer.verify.confirm');
    Route::post('/customer/profile', [AccountController::class, 'updateProfile'])->middleware('throttle:customer-account')->name('customer.profile');
    Route::post('/customer/consent', [AccountController::class, 'consent'])->middleware('throttle:customer-account')->name('customer.consent');
    Route::get('/customer/export', [AccountController::class, 'export'])->middleware('throttle:customer-account')->name('customer.export');
    Route::post('/customer/delete', [AccountController::class, 'destroy'])->middleware('throttle:customer-account')->name('customer.delete');
    Route::post('/customer/logout', [AccountController::class, 'logout'])->middleware('throttle:customer-account')->name('customer.logout');
    Route::get('/loyalty', [LoyaltyController::class, 'show'])->name('customer.loyalty');
    Route::get('/loyalty/rewards', [LoyaltyController::class, 'show'])->name('customer.loyalty.rewards');
    Route::get('/loyalty/account', [LoyaltyController::class, 'account'])->name('customer.loyalty.account');
    Route::post('/loyalty/join', [LoyaltyController::class, 'join'])->middleware('throttle:loyalty-member')->name('customer.loyalty.join');
    Route::post('/loyalty/rewards/{reward}/claim', [LoyaltyController::class, 'claim'])->middleware('throttle:loyalty-member')->where('reward', '[0-9A-Za-z]{26}')->name('customer.loyalty.claim.store');
    Route::get('/loyalty/claims/{claim}', [LoyaltyController::class, 'voucher'])->where('claim', '[0-9A-Za-z]{26}')->name('customer.loyalty.claim');
    Route::post('/beacon/category', [PortalController::class, 'categoryView'])->middleware('throttle:portal-beacon')->name('customer.beacon.category');
    Route::get('/feedback', [FeedbackController::class, 'create'])->name('customer.feedback');
    Route::post('/feedback', [FeedbackController::class, 'store'])->middleware('throttle:feedback')->name('customer.feedback.store');
    Route::get('/feedback/thanks', [FeedbackController::class, 'thanks'])->name('customer.feedback.thanks');
    Route::get('/media/{media}/{variant?}', PublicMediaController::class)->where(['media' => '[0-9A-Za-z]{26}', 'variant' => 'thumb'])->name('customer.media');
});
