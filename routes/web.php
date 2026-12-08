<?php

use App\Http\Controllers\Account\DashboardController;
use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\RestaurantController;
use App\Http\Controllers\Account\SecurityController;
use App\Http\Controllers\Marketing\PageController;
use App\Http\Controllers\Onboarding\InvitationController;
use App\Http\Controllers\Onboarding\RegisterRestaurantController;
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
| Restaurant onboarding (SRS §03): guests register an owner account and a restaurant;
| signed-in users add another restaurant to their account.
*/
Route::middleware('active')->group(function () {
    Route::get('/register', [RegisterRestaurantController::class, 'create'])->name('register');
    Route::post('/register', [RegisterRestaurantController::class, 'store'])->middleware('throttle:registration')->name('register.store');
});

/*
| Employee invitations (ADR-0013): open the emailed link, then sign in and accept, or
| create an account for the invited email. Tokens are 64 hex characters.
*/
Route::middleware(['active', 'throttle:invitation-accept'])->prefix('invitations/{token}')->where(['token' => '[a-f0-9]{64}'])
    ->name('invitations.')->group(function () {
        Route::get('/', [InvitationController::class, 'show'])->name('show');
        Route::post('/accept', [InvitationController::class, 'accept'])->middleware('auth')->name('accept');
        Route::post('/register', [InvitationController::class, 'register'])->middleware('guest')->name('register');
    });

/*
| Signed-in account area, including the restaurant switcher. Restaurant workspaces
| live under /app/{tenant} (routes/tenant.php).
*/
Route::middleware(['auth', 'active'])->prefix('account')->name('account.')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile');

    // Two-step sign-in (ADR-0022 §1); changes need a recently confirmed password.
    // The page asks for the password first; each change checks it was confirmed recently
    // (a POST cannot be replayed through the confirm page, so it sends the user back here).
    Route::get('/security', [SecurityController::class, 'show'])->middleware('password.confirm')->name('security');
    Route::middleware(['throttle:auth'])->prefix('security/two-factor')->name('security.two-factor.')->group(function () {
        Route::post('/', [SecurityController::class, 'start'])->name('start');
        Route::post('/confirm', [SecurityController::class, 'confirm'])->name('confirm');
        Route::post('/cancel', [SecurityController::class, 'cancel'])->name('cancel');
        Route::post('/recovery-codes', [SecurityController::class, 'recoveryCodes'])->name('recovery-codes');
        Route::delete('/', [SecurityController::class, 'disable'])->name('disable');
    });

    Route::middleware('verified')->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('/restaurants', [RestaurantController::class, 'index'])->name('restaurants.index');
        Route::post('/restaurants/{tenant}/switch', [RestaurantController::class, 'switch'])->name('restaurants.switch');
    });
});

/*
| Unmatched URLs run through the web middleware group so the 404 page knows the
| visitor's language, theme and session.
*/
Route::fallback(fn () => abort(404));
