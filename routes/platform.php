<?php

use App\Http\Controllers\Platform\BillingController;
use App\Http\Controllers\Platform\DashboardController;
use App\Http\Controllers\Platform\PlanController;
use App\Http\Controllers\Platform\SettingsController;
use App\Http\Controllers\Platform\TenantController;
use App\Http\Controllers\Platform\TenantStatusController;
use App\Http\Controllers\Platform\UserController;
use Illuminate\Support\Facades\Route;

/*
| Platform administration (SRS §09.1): prefix /platform, names platform.*.
| Middleware (bootstrap/app.php): web, auth, active, verified, platform.
| Each action is authorized by its platform.* permission. Further SRS §09.1 routes
| (analytics, audit-logs) are added by the phases that implement them.
*/
Route::get('/dashboard', DashboardController::class)->name('dashboard');
Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');

Route::get('/tenants', [TenantController::class, 'index'])->name('tenants.index');
Route::get('/tenants/create', [TenantController::class, 'create'])->name('tenants.create');
Route::post('/tenants', [TenantController::class, 'store'])->name('tenants.store');
Route::get('/tenants/{tenant:public_id}', [TenantController::class, 'show'])->name('tenants.show');
Route::patch('/tenants/{tenant:public_id}/status', [TenantStatusController::class, 'update'])->name('tenants.status');

Route::get('/users', [UserController::class, 'index'])->name('users.index');
Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
Route::patch('/users/{user}/status', [UserController::class, 'updateStatus'])->name('users.status');
Route::post('/users/{user}/roles', [UserController::class, 'grantRole'])->name('users.roles.grant');
Route::delete('/users/{user}/roles/{roleCode}', [UserController::class, 'revokeRole'])->where('roleCode', '[a-z_]+')->name('users.roles.revoke');

// Plans, subscriptions, invoices and payments (ADR-0014). {billing*} parameters bind across
// tenants by public id (AppServiceProvider). Changes are rate limited.
Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
Route::get('/plans/create', [PlanController::class, 'create'])->name('plans.create');
Route::get('/plans/{plan:public_id}', [PlanController::class, 'edit'])->name('plans.edit');

Route::get('/subscriptions', [BillingController::class, 'subscriptions'])->name('subscriptions.index');
Route::get('/subscriptions/{billingSubscription}', [BillingController::class, 'subscription'])->name('subscriptions.show');
Route::middleware('throttle:billing')->group(function (): void {
    Route::post('/subscriptions/{billingSubscription}/plan', [BillingController::class, 'changePlan'])->name('subscriptions.plan');
    Route::post('/subscriptions/{billingSubscription}/extend', [BillingController::class, 'extend'])->name('subscriptions.extend');
    Route::post('/subscriptions/{billingSubscription}/renewal', [BillingController::class, 'issueRenewal'])->name('subscriptions.renewal');
    Route::post('/invoices/{billingInvoice}/payments', [BillingController::class, 'recordPayment'])->name('invoices.payments.store');
    Route::post('/invoices/{billingInvoice}/void', [BillingController::class, 'voidInvoice'])->name('invoices.void');
    Route::post('/payments/{billingPayment}/confirm', [BillingController::class, 'confirmPayment'])->name('payments.confirm');
    Route::post('/payments/{billingPayment}/reject', [BillingController::class, 'rejectPayment'])->name('payments.reject');
    Route::put('/settings/billing', [BillingController::class, 'updateInstructions'])->name('settings.billing');
});
Route::get('/invoices', [BillingController::class, 'invoices'])->name('invoices.index');
Route::get('/invoices/{billingInvoice}', [BillingController::class, 'invoice'])->name('invoices.show');
Route::get('/payments', [BillingController::class, 'payments'])->name('payments.index');
