<?php

use App\Http\Controllers\Tenant\Analytics\ReportController;
use App\Http\Controllers\Tenant\AuditLogController;
use App\Http\Controllers\Tenant\BranchController;
use App\Http\Controllers\Tenant\BranchHoursController;
use App\Http\Controllers\Tenant\BrandingController;
use App\Http\Controllers\Tenant\Campaign\CampaignController;
use App\Http\Controllers\Tenant\Campaign\CouponController;
use App\Http\Controllers\Tenant\Customer\CustomerController;
use App\Http\Controllers\Tenant\Customer\VisitController;
use App\Http\Controllers\Tenant\DashboardController;
use App\Http\Controllers\Tenant\EmployeeController;
use App\Http\Controllers\Tenant\Feedback\FeedbackController;
use App\Http\Controllers\Tenant\Feedback\ReviewLinkController;
use App\Http\Controllers\Tenant\Loyalty\LoyaltyController;
use App\Http\Controllers\Tenant\Loyalty\LoyaltyCounterController;
use App\Http\Controllers\Tenant\MediaController;
use App\Http\Controllers\Tenant\Menu\DietaryTagController;
use App\Http\Controllers\Tenant\Menu\MenuAvailabilityController;
use App\Http\Controllers\Tenant\Menu\MenuCategoryImageController;
use App\Http\Controllers\Tenant\Menu\MenuController;
use App\Http\Controllers\Tenant\Menu\MenuItemController;
use App\Http\Controllers\Tenant\Menu\ModifierGroupController;
use App\Http\Controllers\Tenant\Qr\QrCodeController;
use App\Http\Controllers\Tenant\RestaurantSettingsController;
use App\Http\Controllers\Tenant\RoleController;
use App\Http\Controllers\Tenant\SetupController;
use App\Http\Controllers\Tenant\SubscriptionController;
use App\Http\Controllers\Tenant\Support\SupportTicketController;
use App\Http\Controllers\Tenant\TableController;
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

    // Restaurant images (ADR-0015): private files, served only to members of this
    // restaurant; another restaurant's image is not found (404).
    Route::get('/media/{media}', [MediaController::class, 'show'])->name('media.show');

    // Vouchers (SRS §09.2, ADR-0018 §9–14). Outside subscription.active on purpose: vouchers
    // already issued are honoured while the subscription is restricted (ADR-0014). Branch scope
    // and plan checks are in CouponRedemptionService; checks are rate limited per member.
    Route::get('/coupons', [CouponController::class, 'index'])->middleware('tenant.permission:coupons.view')->name('coupons.index');
    Route::post('/coupons/validate', [CouponController::class, 'validateCode'])->middleware(['tenant.permission:coupons.validate', 'throttle:coupon-check'])->name('coupons.validate');
    Route::post('/coupons/redeem', [CouponController::class, 'redeem'])->middleware(['tenant.permission:coupons.redeem', 'throttle:coupon-check'])->name('coupons.redeem');
    Route::post('/coupons/redemptions/{redemption}/reverse', [CouponController::class, 'reverse'])->middleware('tenant.permission:coupons.reverse')->name('coupons.reverse');

    // Customers (SRS §09.2 customers.index, ADR-0019 §8, §10). Outside subscription.active on
    // purpose: customers' data rights (download, erasure) are honoured while restricted.
    Route::get('/customers', [CustomerController::class, 'index'])->middleware('tenant.permission:customers.view')->name('customers.index');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])->middleware('tenant.permission:customers.view')->name('customers.show');
    Route::patch('/customers/{customer}', [CustomerController::class, 'update'])->middleware('tenant.permission:customers.manage')->name('customers.update');
    Route::post('/customers/{customer}/block', [CustomerController::class, 'block'])->middleware('tenant.permission:customers.manage')->name('customers.block');
    Route::post('/customers/{customer}/unblock', [CustomerController::class, 'unblock'])->middleware('tenant.permission:customers.manage')->name('customers.unblock');
    Route::post('/customers/{customer}/erase', [CustomerController::class, 'erase'])->middleware('tenant.permission:customers.manage')->name('customers.erase');
    Route::get('/customers/{customer}/export', [CustomerController::class, 'export'])->middleware(['tenant.permission:customers.export', 'throttle:downloads'])->name('customers.export');
    Route::post('/visits/{visit}/reverse', [VisitController::class, 'reverse'])->middleware('tenant.permission:customers.manage')->name('visits.reverse');

    // Feedback, support and audit log (ADR-0021 §9–17). Outside subscription.active on purpose:
    // customers keep being heard and a restricted restaurant can still reach support.
    Route::get('/feedback', [FeedbackController::class, 'index'])->middleware('tenant.permission:feedback.view')->name('feedback.index');
    Route::get('/feedback/review-links', [ReviewLinkController::class, 'index'])->middleware('tenant.permission:settings.manage')->name('feedback.links.index');
    Route::post('/feedback/review-links', [ReviewLinkController::class, 'store'])->middleware('tenant.permission:settings.manage')->name('feedback.links.store');
    Route::put('/feedback/review-links/{link}', [ReviewLinkController::class, 'update'])->middleware('tenant.permission:settings.manage')->name('feedback.links.update');
    Route::delete('/feedback/review-links/{link}', [ReviewLinkController::class, 'destroy'])->middleware('tenant.permission:settings.manage')->name('feedback.links.destroy');
    Route::put('/feedback/settings', [FeedbackController::class, 'settings'])->middleware('tenant.permission:settings.manage')->name('feedback.settings');
    Route::get('/feedback/{feedback}', [FeedbackController::class, 'show'])->middleware('tenant.permission:feedback.view')->name('feedback.show');
    Route::post('/feedback/{feedback}/responses', [FeedbackController::class, 'respond'])->middleware('tenant.permission:feedback.respond')->name('feedback.respond');
    Route::post('/feedback/{feedback}/hide', [FeedbackController::class, 'hide'])->middleware('tenant.permission:feedback.respond')->name('feedback.hide');
    Route::post('/feedback/{feedback}/restore', [FeedbackController::class, 'restore'])->middleware('tenant.permission:feedback.respond')->name('feedback.restore');
    Route::post('/feedback/{feedback}/archive', [FeedbackController::class, 'archive'])->middleware('tenant.permission:feedback.respond')->name('feedback.archive');

    Route::get('/support', [SupportTicketController::class, 'index'])->middleware('tenant.permission:dashboard.view')->name('support.index');
    Route::post('/support', [SupportTicketController::class, 'store'])->middleware(['tenant.permission:dashboard.view', 'throttle:support'])->name('support.store');
    Route::get('/support/{ticket}', [SupportTicketController::class, 'show'])->middleware('tenant.permission:dashboard.view')->name('support.show');
    Route::post('/support/{ticket}/messages', [SupportTicketController::class, 'reply'])->middleware(['tenant.permission:dashboard.view', 'throttle:support'])->name('support.reply');
    Route::post('/announcements/{announcement}/dismiss', [SupportTicketController::class, 'dismiss'])->name('announcements.dismiss');

    Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('tenant.permission:audit_logs.view')->name('audit-logs.index');

    // Loyalty rewards at the counter (SRS §09.2 POST /loyalty/redeem, ADR-0020 §2, §10, §12).
    // Outside subscription.active and the plan feature on purpose: reward vouchers already issued
    // are honoured while restricted (LoyaltyRewardService::redeemable decides).
    Route::get('/loyalty/redeem', [LoyaltyCounterController::class, 'redeemPage'])->middleware('tenant.permission:loyalty.redeem')->name('loyalty.redeem.page');
    Route::post('/loyalty/redeem', [LoyaltyCounterController::class, 'redeem'])->middleware(['tenant.permission:loyalty.redeem', 'throttle:loyalty-staff'])->name('loyalty.redeem');
    Route::post('/loyalty/redemptions/{redemption}/reverse', [LoyaltyCounterController::class, 'reverse'])->middleware('tenant.permission:loyalty.adjust')->name('loyalty.redemptions.reverse');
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

    // Restaurant configuration (SRS §03, ADR-0015)
    Route::get('/setup', [SetupController::class, 'show'])->middleware('tenant.permission:dashboard.view')->name('setup');
    Route::get('/settings', [RestaurantSettingsController::class, 'edit'])->middleware('tenant.permission:settings.manage')->name('settings.edit');
    Route::put('/settings/profile', [RestaurantSettingsController::class, 'updateProfile'])->middleware('tenant.permission:settings.manage')->name('settings.profile');
    Route::put('/settings/social', [RestaurantSettingsController::class, 'updateSocial'])->middleware('tenant.permission:settings.manage')->name('settings.social');
    Route::get('/branding', [BrandingController::class, 'edit'])->middleware('tenant.permission:branding.manage')->name('branding.edit');
    Route::post('/branding/{purpose}', [BrandingController::class, 'storeImage'])->middleware(['tenant.permission:branding.manage', 'throttle:uploads'])->whereIn('purpose', ['logo', 'cover'])->name('branding.image.store');
    Route::delete('/branding/{purpose}', [BrandingController::class, 'destroyImage'])->middleware('tenant.permission:branding.manage')->whereIn('purpose', ['logo', 'cover'])->name('branding.image.destroy');

    // Branches; hours and tables are branch-scoped (tenant.branch) and nested bindings are
    // scoped to the branch, so another branch's table or exception is not found.
    Route::get('/branches/{branch}/hours', [BranchHoursController::class, 'edit'])->middleware(['tenant.permission:branches.update', 'tenant.branch'])->name('branches.hours.edit');
    Route::put('/branches/{branch}/hours', [BranchHoursController::class, 'update'])->middleware(['tenant.permission:branches.update', 'tenant.branch'])->name('branches.hours.update');
    Route::post('/branches/{branch}/hour-exceptions', [BranchHoursController::class, 'storeException'])->middleware(['tenant.permission:branches.update', 'tenant.branch'])->name('branches.hours.exceptions.store');
    Route::delete('/branches/{branch}/hour-exceptions/{hourException}', [BranchHoursController::class, 'destroyException'])->middleware(['tenant.permission:branches.update', 'tenant.branch'])->scopeBindings()->name('branches.hours.exceptions.destroy');

    Route::get('/branches/{branch}/tables', [TableController::class, 'index'])->middleware(['tenant.permission:branches.view', 'tenant.branch'])->name('branches.tables.index');
    Route::post('/branches/{branch}/tables', [TableController::class, 'store'])->middleware(['tenant.permission:branches.update', 'tenant.branch'])->name('branches.tables.store');
    Route::post('/branches/{branch}/tables/range', [TableController::class, 'storeRange'])->middleware(['tenant.permission:branches.update', 'tenant.branch'])->name('branches.tables.range');
    Route::get('/branches/{branch}/tables/{table}/edit', [TableController::class, 'edit'])->middleware(['tenant.permission:branches.update', 'tenant.branch'])->scopeBindings()->name('branches.tables.edit');
    Route::put('/branches/{branch}/tables/{table}', [TableController::class, 'update'])->middleware(['tenant.permission:branches.update', 'tenant.branch'])->scopeBindings()->name('branches.tables.update');
    Route::patch('/branches/{branch}/tables/{table}/status', [TableController::class, 'updateStatus'])->middleware(['tenant.permission:branches.update', 'tenant.branch'])->scopeBindings()->name('branches.tables.status');
    Route::delete('/branches/{branch}/tables/{table}', [TableController::class, 'destroy'])->middleware(['tenant.permission:branches.update', 'tenant.branch'])->scopeBindings()->name('branches.tables.destroy');

    Route::get('/branches/create', [BranchController::class, 'create'])->middleware('tenant.permission:branches.create')->name('branches.create');
    Route::post('/branches', [BranchController::class, 'store'])->middleware('tenant.permission:branches.create')->name('branches.store');
    Route::get('/branches/{branch}/edit', [BranchController::class, 'edit'])->middleware(['tenant.permission:branches.update', 'tenant.branch'])->name('branches.edit');
    Route::put('/branches/{branch}', [BranchController::class, 'update'])->middleware(['tenant.permission:branches.update', 'tenant.branch'])->name('branches.update');
    Route::post('/branches/{branch}/primary', [BranchController::class, 'makePrimary'])->middleware(['tenant.permission:branches.update', 'tenant.branch'])->name('branches.primary');
    Route::delete('/branches/{branch}', [BranchController::class, 'destroy'])->middleware(['tenant.permission:branches.delete', 'tenant.branch'])->name('branches.destroy');

    // Digital menu (SRS §04, §07.4, ADR-0016). Changing menus, categories, items, modifiers
    // and tags needs all-branch scope (MenuPolicy); branch prices and availability are
    // checked per branch. Previews are for staff only; customers come in Phase 07.
    Route::get('/menus', [MenuController::class, 'index'])->middleware('tenant.permission:menus.view')->name('menus.index');
    Route::post('/menus', [MenuController::class, 'store'])->middleware('tenant.permission:menus.create')->name('menus.store');
    Route::get('/menus/{menu}', [MenuController::class, 'show'])->middleware('tenant.permission:menus.view')->name('menus.show');
    Route::get('/menus/{menu}/preview', [MenuController::class, 'preview'])->middleware('tenant.permission:menus.view')->name('menus.preview');
    Route::put('/menus/{menu}', [MenuController::class, 'update'])->middleware('tenant.permission:menus.update')->name('menus.update');
    Route::put('/menus/{menu}/branches', [MenuController::class, 'branches'])->middleware('tenant.permission:menus.update')->name('menus.branches');
    Route::put('/menus/{menu}/schedule', [MenuController::class, 'schedule'])->middleware('tenant.permission:menus.update')->name('menus.schedule');
    Route::post('/menus/{menu}/move', [MenuController::class, 'move'])->middleware('tenant.permission:menus.update')->name('menus.move');
    Route::post('/menus/{menu}/publish', [MenuController::class, 'publish'])->middleware('tenant.permission:menus.publish')->name('menus.publish');
    Route::post('/menus/{menu}/{action}', [MenuController::class, 'transition'])->middleware('tenant.permission:menus.publish')->whereIn('action', ['unpublish', 'archive', 'restore'])->name('menus.transition');
    Route::delete('/menus/{menu}', [MenuController::class, 'destroy'])->middleware('tenant.permission:menus.delete')->name('menus.destroy');
    Route::post('/menus/{menu}/categories/{category}/image', [MenuCategoryImageController::class, 'store'])->middleware(['tenant.permission:menus.update', 'throttle:uploads'])->scopeBindings()->name('menus.categories.image.store');
    Route::delete('/menus/{menu}/categories/{category}/image', [MenuCategoryImageController::class, 'destroy'])->middleware('tenant.permission:menus.update')->scopeBindings()->name('menus.categories.image.destroy');

    Route::get('/menu-items', [MenuItemController::class, 'index'])->middleware('tenant.permission:menus.view')->name('menu-items.index');
    Route::get('/menu-items/create', [MenuItemController::class, 'create'])->middleware('tenant.permission:menus.create')->name('menu-items.create');
    Route::get('/menu-items/{item}/edit', [MenuItemController::class, 'edit'])->middleware('tenant.permission:menus.update')->name('menu-items.edit');
    Route::patch('/menu-items/{item}/status', [MenuItemController::class, 'status'])->middleware('tenant.permission:menus.update')->name('menu-items.status');
    Route::post('/menu-items/{item}/duplicate', [MenuItemController::class, 'duplicate'])->middleware('tenant.permission:menus.create')->name('menu-items.duplicate');
    Route::delete('/menu-items/{item}', [MenuItemController::class, 'destroy'])->middleware('tenant.permission:menus.delete')->name('menu-items.destroy');
    Route::post('/menu-items/{item}/images', [MenuItemController::class, 'storeImage'])->middleware(['tenant.permission:menus.update', 'throttle:uploads'])->name('menu-items.images.store');
    Route::post('/menu-items/{item}/images/{image}/primary', [MenuItemController::class, 'primaryImage'])->middleware('tenant.permission:menus.update')->name('menu-items.images.primary');
    Route::delete('/menu-items/{item}/images/{image}', [MenuItemController::class, 'destroyImage'])->middleware('tenant.permission:menus.update')->name('menu-items.images.destroy');

    Route::get('/menu-availability', [MenuAvailabilityController::class, 'show'])->middleware('tenant.permission:menus.update')->name('menu-availability');

    Route::get('/modifier-groups', [ModifierGroupController::class, 'index'])->middleware('tenant.permission:menus.view')->name('modifier-groups.index');
    Route::get('/modifier-groups/create', [ModifierGroupController::class, 'create'])->middleware('tenant.permission:menus.update')->name('modifier-groups.create');
    Route::post('/modifier-groups', [ModifierGroupController::class, 'store'])->middleware('tenant.permission:menus.update')->name('modifier-groups.store');
    Route::get('/modifier-groups/{group}/edit', [ModifierGroupController::class, 'edit'])->middleware('tenant.permission:menus.update')->name('modifier-groups.edit');
    Route::put('/modifier-groups/{group}', [ModifierGroupController::class, 'update'])->middleware('tenant.permission:menus.update')->name('modifier-groups.update');
    Route::delete('/modifier-groups/{group}', [ModifierGroupController::class, 'destroy'])->middleware('tenant.permission:menus.update')->name('modifier-groups.destroy');
    Route::post('/dietary-tags', [DietaryTagController::class, 'store'])->middleware('tenant.permission:menus.update')->name('dietary-tags.store');
    Route::delete('/dietary-tags/{tag}', [DietaryTagController::class, 'destroy'])->middleware('tenant.permission:menus.update')->name('dietary-tags.destroy');

    // QR codes (SRS §09.2, ADR-0017). Branch scope per code through QrCodePolicy; codes are
    // deactivated, never deleted. Downloads are files built on request (nothing stored).
    Route::get('/qr-codes', [QrCodeController::class, 'index'])->middleware('tenant.permission:qr_codes.view')->name('qr-codes.index');
    Route::get('/qr-codes/create', [QrCodeController::class, 'create'])->middleware('tenant.permission:qr_codes.create')->name('qr-codes.create');
    Route::post('/qr-codes/tables', [QrCodeController::class, 'tables'])->middleware('tenant.permission:qr_codes.create')->name('qr-codes.tables');
    Route::get('/qr-codes/{qr}/edit', [QrCodeController::class, 'edit'])->middleware('tenant.permission:qr_codes.update')->name('qr-codes.edit');
    Route::get('/qr-codes/{qr}/download', [QrCodeController::class, 'download'])->middleware(['tenant.permission:qr_codes.download', 'throttle:downloads'])->name('qr-codes.download');
    Route::patch('/qr-codes/{qr}/status', [QrCodeController::class, 'status'])->middleware('tenant.permission:qr_codes.deactivate')->name('qr-codes.status');
    // Campaigns (SRS §09.2, ADR-0018). Managing needs all-branch scope (CampaignPolicy).
    // Reports (SRS §09.2 reports.index, ADR-0021 §5–8). Plan limits and branch scope are
    // applied in ReportService; exports also need the reports.export plan feature.
    Route::get('/reports', [ReportController::class, 'index'])->middleware('tenant.permission:reports.view')->name('reports.index');
    Route::post('/reports/export', [ReportController::class, 'export'])->middleware(['tenant.permission:reports.export', 'throttle:exports'])->name('reports.export');
    Route::get('/reports/exports/{export}', [ReportController::class, 'download'])->middleware(['tenant.permission:reports.export', 'throttle:downloads'])->name('reports.exports.download');

    // Verified visits (ADR-0019 §11): staff record a purchase with the receipt.
    Route::get('/visits', [VisitController::class, 'index'])->middleware('tenant.permission:visits.record')->name('visits.index');

    // Loyalty (SRS §09.2 loyalty.*, ADR-0020). Configuration needs loyalty.configure with
    // all-branch scope (LoyaltyProgramPolicy); awarding and adjusting are checked per branch in
    // the services. One live programme per restaurant.
    Route::middleware('feature:loyalty.points.enabled,loyalty.visits.enabled')->group(function (): void {
        Route::get('/loyalty', [LoyaltyController::class, 'index'])->middleware('tenant.permission:loyalty.view')->name('loyalty.index');
        Route::get('/loyalty/programs/create', [LoyaltyController::class, 'create'])->middleware('tenant.permission:loyalty.configure')->name('loyalty.programs.create');
        Route::get('/loyalty/programs/{program}/edit', [LoyaltyController::class, 'edit'])->middleware('tenant.permission:loyalty.configure')->name('loyalty.programs.edit');
        Route::post('/loyalty/programs/{program}/activate', [LoyaltyController::class, 'activate'])->middleware('tenant.permission:loyalty.configure')->name('loyalty.programs.activate');
        Route::post('/loyalty/programs/{program}/pause', [LoyaltyController::class, 'pause'])->middleware('tenant.permission:loyalty.configure')->name('loyalty.programs.pause');
        Route::post('/loyalty/programs/{program}/resume', [LoyaltyController::class, 'resume'])->middleware('tenant.permission:loyalty.configure')->name('loyalty.programs.resume');
        Route::post('/loyalty/programs/{program}/archive', [LoyaltyController::class, 'archive'])->middleware('tenant.permission:loyalty.configure')->name('loyalty.programs.archive');
        Route::get('/loyalty/programs/{program}/rewards/create', [LoyaltyController::class, 'createReward'])->middleware('tenant.permission:loyalty.configure')->name('loyalty.rewards.create');
        Route::post('/loyalty/programs/{program}/rewards', [LoyaltyController::class, 'storeReward'])->middleware('tenant.permission:loyalty.configure')->name('loyalty.rewards.store');
        Route::get('/loyalty/rewards/{reward}/edit', [LoyaltyController::class, 'editReward'])->middleware('tenant.permission:loyalty.configure')->name('loyalty.rewards.edit');
        Route::put('/loyalty/rewards/{reward}', [LoyaltyController::class, 'updateReward'])->middleware('tenant.permission:loyalty.configure')->name('loyalty.rewards.update');
        Route::post('/loyalty/rewards/{reward}/status', [LoyaltyController::class, 'rewardStatus'])->middleware('tenant.permission:loyalty.configure')->name('loyalty.rewards.status');
        Route::post('/loyalty/rewards/{reward}/image', [LoyaltyController::class, 'storeRewardImage'])->middleware(['tenant.permission:loyalty.configure', 'throttle:uploads'])->name('loyalty.rewards.image.store');
        Route::delete('/loyalty/rewards/{reward}/image', [LoyaltyController::class, 'destroyRewardImage'])->middleware('tenant.permission:loyalty.configure')->name('loyalty.rewards.image.destroy');
        Route::get('/loyalty/accounts/{account}', [LoyaltyController::class, 'account'])->middleware('tenant.permission:loyalty.view')->name('loyalty.accounts.show');
        Route::post('/loyalty/accounts/{account}/adjust', [LoyaltyController::class, 'adjust'])->middleware(['tenant.permission:loyalty.adjust', 'throttle:loyalty-staff'])->name('loyalty.adjust');
        Route::post('/loyalty/claims/{claim}/void', [LoyaltyController::class, 'voidClaim'])->middleware('tenant.permission:loyalty.adjust')->name('loyalty.claims.void');
        Route::get('/loyalty/award', [LoyaltyCounterController::class, 'awardPage'])->middleware('tenant.permission:loyalty.award')->name('loyalty.award.page');
        Route::post('/loyalty/award', [LoyaltyCounterController::class, 'award'])->middleware(['tenant.permission:loyalty.award', 'throttle:loyalty-staff'])->name('loyalty.award');
    });

    Route::middleware('feature:campaigns.enabled')->group(function (): void {
        Route::get('/campaigns', [CampaignController::class, 'index'])->middleware('tenant.permission:campaigns.view')->name('campaigns.index');
        Route::get('/campaigns/create', [CampaignController::class, 'create'])->middleware('tenant.permission:campaigns.create')->name('campaigns.create');
        Route::get('/campaigns/{campaign}', [CampaignController::class, 'show'])->middleware('tenant.permission:campaigns.view')->name('campaigns.show');
        Route::get('/campaigns/{campaign}/edit', [CampaignController::class, 'edit'])->middleware('tenant.permission:campaigns.update')->name('campaigns.edit');
        Route::post('/campaigns/{campaign}/publish', [CampaignController::class, 'publish'])->middleware('tenant.permission:campaigns.publish')->name('campaigns.publish');
        Route::post('/campaigns/{campaign}/pause', [CampaignController::class, 'pause'])->middleware('tenant.permission:campaigns.pause')->name('campaigns.pause');
        Route::post('/campaigns/{campaign}/resume', [CampaignController::class, 'resume'])->middleware('tenant.permission:campaigns.pause')->name('campaigns.resume');
        Route::post('/campaigns/{campaign}/end', [CampaignController::class, 'end'])->middleware('tenant.permission:campaigns.pause')->name('campaigns.end');
        Route::post('/campaigns/{campaign}/archive', [CampaignController::class, 'archive'])->middleware('tenant.permission:campaigns.update')->name('campaigns.archive');
        Route::post('/campaigns/{campaign}/banner', [CampaignController::class, 'storeBanner'])->middleware(['tenant.permission:campaigns.update', 'throttle:uploads'])->name('campaigns.banner.store');
        Route::delete('/campaigns/{campaign}/banner', [CampaignController::class, 'destroyBanner'])->middleware('tenant.permission:campaigns.update')->name('campaigns.banner.destroy');
    });

    Route::get('/branches/{branch}/qr-sheet', [QrCodeController::class, 'sheet'])->middleware(['tenant.permission:qr_codes.download', 'tenant.branch', 'throttle:downloads'])->name('qr-codes.sheet');
});
