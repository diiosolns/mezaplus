<?php

use App\Http\Controllers\Tenant\DashboardController;
use Illuminate\Support\Facades\Route;

/*
| Restaurant (tenant) workspace — SRS §09.2. Registered in bootstrap/app.php with
| prefix /app/{tenant}, names tenant.*, middleware:
|   web, auth, active, verified, tenant.resolve, tenant.membership
| Each route adds tenant.active (or tenant.active:setup to let the owner of a pending
| restaurant in) and its permission (module.action). Phase 03+ add further modules;
| subscription/feature middleware arrives in Phase 04.
*/
Route::get('/', [DashboardController::class, 'home'])->name('home');

Route::get('/dashboard', [DashboardController::class, 'show'])
    ->middleware(['tenant.active:setup', 'can:dashboard.view'])
    ->name('dashboard');
