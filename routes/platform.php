<?php

use App\Http\Controllers\Platform\DashboardController;
use App\Http\Controllers\Platform\SettingsController;
use Illuminate\Support\Facades\Route;

/*
| Platform administration (SRS §09.1): prefix /platform, names platform.*.
| Middleware (bootstrap/app.php): web, auth, active, verified, platform.
| Further SRS §09.1 routes (tenants, plans, subscriptions, invoices, payments,
| analytics, audit-logs) are added by the phases that implement them.
*/
Route::get('/dashboard', DashboardController::class)->name('dashboard');
Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
