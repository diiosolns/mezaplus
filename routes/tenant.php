<?php

use App\Http\Controllers\Tenant\BranchController;
use App\Http\Controllers\Tenant\DashboardController;
use App\Http\Controllers\Tenant\EmployeeController;
use App\Http\Controllers\Tenant\RoleController;
use App\Http\Controllers\Tenant\SubscriptionController;
use Illuminate\Support\Facades\Route;

/*
| Restaurant (tenant) workspace — SRS §09.2. Registered in bootstrap/app.php with
| prefix /app/{tenant}, names tenant.*, middleware:
|   web, auth, active, verified, tenant.resolve, tenant.membership
| Each route adds tenant.active (or tenant.active:setup to let the owner of a pending
| restaurant in), its permission (tenant.permission:module.action) and, for branch
| routes, tenant.branch. Controllers authorize again with policies (authority over the
| target record). {role} is bound in AppServiceProvider (system roles or this tenant's
| own). Workspace modules also add subscription.active (ADR-0014) and, where a plan
| feature gates them, feature:<code>.
*/

Route::get('/', [DashboardController::class, 'home'])->name('home');

Route::get('/dashboard', [DashboardController::class, 'show'])
    ->middleware(['tenant.active:setup', 'tenant.permission:dashboard.view'])
    ->name('dashboard');

Route::middleware('tenant.active')->group(function (): void {
    // Subscription & billing (SRS §07.1, ADR-0014). Never behind subscription.active, so a
    // restricted restaurant can always see its invoices, report a payment and recover.
    Route::get('/subscription', [SubscriptionController::class, 'show'])->middleware('tenant.permission:subscription.view')->name('subscription.show');
    Route::post('/subscription/renew', [SubscriptionController::class, 'renew'])->middleware('tenant.permission:subscription.manage')->name('subscription.renew');
    Route::post('/subscription/plan', [SubscriptionController::class, 'changePlan'])->middleware('tenant.permission:subscription.manage')->name('subscription.plan');
    Route::post('/subscription/cancel', [SubscriptionController::class, 'cancel'])->middleware(['tenant.permission:subscription.manage', 'throttle:auth'])->name('subscription.cancel');
    Route::post('/subscription/resume', [SubscriptionController::class, 'resume'])->middleware('tenant.permission:subscription.manage')->name('subscription.resume');
    Route::get('/subscription/invoices/{invoice}', [SubscriptionController::class, 'invoice'])->middleware('tenant.permission:subscription.view')->name('subscription.invoice');
    Route::post('/subscription/invoices/{invoice}/payments', [SubscriptionController::class, 'submitPayment'])->middleware(['tenant.permission:subscription.view', 'throttle:billing'])->name('subscription.payments.store');

    // Recovery while restricted: see people and branches, and deactivate them to get
    // under the plan's limits (reactivation is quota-checked in the services).
    Route::get('/employees', [EmployeeController::class, 'index'])->middleware('tenant.permission:employees.view')->name('employees.index');
    Route::get('/employees/{membership}', [EmployeeController::class, 'show'])->middleware('tenant.permission:employees.view')->name('employees.show')->where('membership', '(?!create$)[^/]+');
    Route::patch('/employees/{membership}/status', [EmployeeController::class, 'updateStatus'])->middleware('tenant.permission:employees.deactivate')->name('employees.status');
    Route::get('/branches', [BranchController::class, 'index'])->middleware('tenant.permission:branches.view')->name('branches.index');
    Route::patch('/branches/{branch}/status', [BranchController::class, 'updateStatus'])->middleware(['tenant.permission:branches.update', 'tenant.branch'])->name('branches.status');
});

Route::middleware(['tenant.active', 'subscription.active'])->group(function (): void {
    // Employees (SRS §03 employee management)
    Route::get('/employees/create', [EmployeeController::class, 'create'])->middleware('tenant.permission:employees.create')->name('employees.create');
    Route::post('/employees', [EmployeeController::class, 'store'])->middleware(['tenant.permission:employees.create', 'throttle:invitations'])->name('employees.store');
    Route::put('/employees/{membership}/access', [EmployeeController::class, 'updateAccess'])->middleware('tenant.permission:employees.update')->name('employees.access.update');
    Route::put('/employees/{membership}/details', [EmployeeController::class, 'updateDetails'])->middleware('tenant.permission:employees.update')->name('employees.details.update');
    Route::post('/employees/{membership}/ownership', [EmployeeController::class, 'transferOwnership'])->middleware('throttle:auth')->name('employees.ownership');

    // Roles
    Route::get('/roles', [RoleController::class, 'index'])->middleware('tenant.permission:roles.view')->name('roles.index');
    Route::get('/roles/create', [RoleController::class, 'create'])->middleware('tenant.permission:roles.manage')->name('roles.create');
    Route::post('/roles', [RoleController::class, 'store'])->middleware('tenant.permission:roles.manage')->name('roles.store');
    Route::get('/roles/{role}', [RoleController::class, 'show'])->middleware('tenant.permission:roles.view')->name('roles.show');
    Route::get('/roles/{role}/edit', [RoleController::class, 'edit'])->middleware('tenant.permission:roles.manage')->name('roles.edit');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->middleware('tenant.permission:roles.manage')->name('roles.update');
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->middleware('tenant.permission:roles.manage')->name('roles.destroy');

    // Branches (basic; Phase 05 adds hours, tables and profile)
    Route::get('/branches/create', [BranchController::class, 'create'])->middleware('tenant.permission:branches.create')->name('branches.create');
    Route::post('/branches', [BranchController::class, 'store'])->middleware('tenant.permission:branches.create')->name('branches.store');
    Route::get('/branches/{branch}/edit', [BranchController::class, 'edit'])->middleware(['tenant.permission:branches.update', 'tenant.branch'])->name('branches.edit');
    Route::put('/branches/{branch}', [BranchController::class, 'update'])->middleware(['tenant.permission:branches.update', 'tenant.branch'])->name('branches.update');
    Route::post('/branches/{branch}/primary', [BranchController::class, 'makePrimary'])->middleware(['tenant.permission:branches.update', 'tenant.branch'])->name('branches.primary');
    Route::delete('/branches/{branch}', [BranchController::class, 'destroy'])->middleware(['tenant.permission:branches.delete', 'tenant.branch'])->name('branches.destroy');
});
