<?php

use App\Http\Controllers\Account\DashboardController;
use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Marketing\PageController;
use App\Http\Controllers\Preferences\LocaleController;
use App\Http\Controllers\Preferences\ThemeController;
use Illuminate\Support\Facades\Route;

/*
| Marketing website (SRS §11). Public, cacheable, no tenant data.
*/
Route::controller(PageController::class)->name('')->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('/features', 'features')->name('marketing.features');
    Route::get('/pricing', 'pricing')->name('marketing.pricing');
    Route::get('/demo', 'demo')->name('marketing.demo');
    Route::get('/faq', 'faq')->name('marketing.faq');
    Route::get('/contact', 'contact')->name('marketing.contact');
});

/*
| Preferences: available to guests and users.
*/
Route::middleware('throttle:preferences')->group(function () {
    Route::post('/locale', [LocaleController::class, 'update'])->name('preferences.locale');
    Route::post('/theme', [ThemeController::class, 'update'])->name('preferences.theme');
});

require __DIR__.'/auth.php';

/*
| Signed-in account area. Restaurant workspaces (/app/{tenant}) arrive in Phase 02.
*/
Route::middleware(['auth', 'active'])->prefix('account')->name('account.')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile');

    Route::middleware('verified')->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
    });
});

/*
| Unmatched URLs run through the web middleware group so the 404 page knows the
| visitor's language, theme and session.
*/
Route::fallback(fn () => abort(404));
