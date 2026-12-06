<?php

use App\Http\Controllers\Platform\DashboardController;
use App\Http\Controllers\Platform\SettingsController;
use App\Http\Controllers\Platform\TenantController;
use App\Http\Controllers\Platform\TenantStatusController;
use Illuminate\Support\Facades\Route;

/*
| Platform administration (SRS §09.1): prefix /platform, names platform.*.
| Middleware (bootstrap/app.php): web, auth, active, verified, platform.
| Each action is authorized by its platform.* permission. Further SRS §09.1 routes
| (plans, subscriptions, invoices, payments, analytics, audit-logs) are added by the
| phases that implement them.
*/
Route::get('/dashboard', DashboardController::class)->name('dashboard');
Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');

Route::get('/tenants', [TenantController::class, 'index'])->name('tenants.index');
Route::get('/tenants/create', [TenantController::class, 'create'])->name('tenants.create');
Route::post('/tenants', [TenantController::class, 'store'])->name('tenants.store');
Route::get('/tenants/{tenant:public_id}', [TenantController::class, 'show'])->name('tenants.show');
Route::patch('/tenants/{tenant:public_id}/status', [TenantStatusController::class, 'update'])->name('tenants.status');
