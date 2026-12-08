<?php

namespace App\Support\Access;

use App\Enums\Access\PermissionScope;

/**
 * Single source of truth for permission codes and system roles (SRS §08). Seeded into
 * permissions / roles / role_permissions by AccessCatalogSeeder (idempotent). Codes follow
 * module.action; platform codes are prefixed "platform." so the two scopes never collide.
 *
 * Phase 02 defines the whole SRS catalogue so later phases only attach routes and policies.
 * Phase 03 adds custom tenant roles and the role/employee screens.
 */
final class PermissionCatalog
{
    public const PLATFORM_OWNER = 'owner';

    public const TENANT_OWNER = 'owner';

    /** Restaurant permissions that only the owner membership holds; never put in any role (ADR-0013). */
    public const OWNER_ONLY = ['subscription.manage'];

    /**
     * Platform permissions: code => [name, module].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function platformPermissions(): array
    {
        return [
            'platform.access' => ['Open the platform administration area', 'platform'],
            'platform.tenants.view' => ['View restaurants', 'tenants'],
            'platform.tenants.create' => ['Create restaurants', 'tenants'],
            'platform.tenants.status' => ['Approve, activate, suspend and archive restaurants', 'tenants'],
            'platform.users.view' => ['View user accounts', 'users'],
            'platform.users.manage' => ['Suspend and reactivate user accounts', 'users'],
            'platform.roles.manage' => ['Grant and revoke platform roles', 'roles'],
            'platform.plans.view' => ['View subscription plans', 'plans'],
            'platform.plans.manage' => ['Create and edit subscription plans, prices and limits', 'plans'],
            'platform.billing.view' => ['View subscriptions, invoices and payments', 'billing'],
            'platform.billing.manage' => ['Record and confirm payments, issue and void invoices, change subscriptions', 'billing'],
            'platform.settings.manage' => ['Manage platform settings', 'settings'],
            'platform.audit.view' => ['View platform audit logs', 'audit'],
            'platform.analytics.view' => ['View platform analytics', 'analytics'],
            'platform.announcements.manage' => ['Create, publish and archive announcements', 'announcements'],
            'platform.support.view' => ['View support tickets', 'support'],
            'platform.support.manage' => ['Reply to, assign and close support tickets', 'support'],
            'platform.health.view' => ['View scheduled tasks, queue and failed jobs', 'health'],
            'platform.jobs.manage' => ['Retry and delete failed jobs', 'health'],
        ];
    }

    /**
     * Tenant permissions (SRS §08 permission catalog): code => [name, module].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function tenantPermissions(): array
    {
        $modules = [
            'dashboard' => ['view'],
            'branches' => ['view', 'create', 'update', 'delete'],
            'employees' => ['view', 'create', 'update', 'deactivate'],
            'roles' => ['view', 'manage'],
            'menus' => ['view', 'create', 'update', 'publish', 'delete'],
            'qr_codes' => ['view', 'create', 'update', 'download', 'deactivate'],
            'campaigns' => ['view', 'create', 'update', 'publish', 'pause'],
            'coupons' => ['view', 'validate', 'redeem', 'reverse'],
            'loyalty' => ['view', 'configure', 'award', 'adjust', 'redeem'],
            'customers' => ['view', 'manage', 'export'],
            // Staff-verified visits (ADR-0019 §11, addition to the SRS catalogue).
            'visits' => ['record'],
            'feedback' => ['view', 'respond'],
            'reports' => ['view', 'export'],
            'branding' => ['manage'],
            'settings' => ['manage'],
            'subscription' => ['view', 'manage'],
            'audit_logs' => ['view'],
        ];

        $out = [];
        foreach ($modules as $module => $actions) {
            foreach ($actions as $action) {
                $out["{$module}.{$action}"] = [ucfirst(str_replace('_', ' ', $module)).': '.$action, $module];
            }
        }

        return $out;
    }

    /**
     * Platform roles (SRS §08 "Default platform roles: Owner, Administrator and Support").
     *
     * @return array<string, array{name: string, permissions: list<string>}>
     */
    public static function platformRoles(): array
    {
        return [
            'owner' => ['name' => 'Owner', 'permissions' => array_keys(self::platformPermissions())],
            'administrator' => ['name' => 'Administrator', 'permissions' => [
                'platform.access', 'platform.tenants.view', 'platform.tenants.create', 'platform.tenants.status',
                'platform.users.view', 'platform.users.manage', 'platform.audit.view',
                'platform.plans.view', 'platform.billing.view', 'platform.billing.manage',
                'platform.analytics.view', 'platform.announcements.manage', 'platform.support.view',
                'platform.support.manage', 'platform.health.view',
            ]],
            'support' => ['name' => 'Support', 'permissions' => [
                'platform.access', 'platform.tenants.view', 'platform.users.view', 'platform.audit.view',
                'platform.plans.view', 'platform.billing.view', 'platform.support.view', 'platform.support.manage',
                'platform.health.view',
            ]],
        ];
    }

    /**
     * System restaurant roles (SRS §08), following the capability matrix. Roles the matrix
     * does not detail (Branch Manager, Analyst, Read Only) use the narrowest reasonable set
     * (owner-approved, ADR-0013); restaurants define further custom roles themselves.
     *
     * @return array<string, array{name: string, permissions: list<string>}>
     */
    public static function tenantRoles(): array
    {
        $all = array_keys(self::tenantPermissions());
        $views = array_values(array_filter($all, fn (string $c) => str_ends_with($c, '.view')));

        return [
            'owner' => ['name' => 'Owner', 'permissions' => $all],
            'manager' => ['name' => 'Manager', 'permissions' => array_values(array_diff($all, [
                'subscription.view', 'subscription.manage',
            ]))],
            'branch_manager' => ['name' => 'Branch Manager', 'permissions' => [
                'dashboard.view', 'branches.view', 'employees.view', 'menus.view', 'menus.update',
                'qr_codes.view', 'campaigns.view', 'coupons.view', 'coupons.validate', 'coupons.redeem',
                'loyalty.view', 'loyalty.award', 'loyalty.redeem', 'customers.view', 'visits.record', 'feedback.view',
                'feedback.respond', 'reports.view',
            ]],
            'menu_manager' => ['name' => 'Menu Manager', 'permissions' => [
                'dashboard.view', 'menus.view', 'menus.create', 'menus.update', 'menus.publish', 'menus.delete',
            ]],
            'marketing_manager' => ['name' => 'Marketing Manager', 'permissions' => [
                'dashboard.view', 'qr_codes.view', 'qr_codes.create', 'qr_codes.update', 'qr_codes.download',
                'qr_codes.deactivate', 'campaigns.view', 'campaigns.create', 'campaigns.update',
                'campaigns.publish', 'campaigns.pause', 'loyalty.view', 'loyalty.configure',
                'customers.view', 'reports.view',
            ]],
            'waiter' => ['name' => 'Waiter', 'permissions' => [
                'dashboard.view', 'coupons.view', 'coupons.validate',
            ]],
            'cashier' => ['name' => 'Cashier', 'permissions' => [
                'dashboard.view', 'coupons.view', 'coupons.validate', 'coupons.redeem',
                'loyalty.view', 'loyalty.award', 'loyalty.redeem', 'visits.record',
            ]],
            'analyst' => ['name' => 'Analyst', 'permissions' => [
                'dashboard.view', 'reports.view', 'reports.export', 'customers.view', 'feedback.view',
            ]],
            'read_only' => ['name' => 'Read Only', 'permissions' => array_values(array_diff($views, [
                'subscription.view', 'audit_logs.view',
            ]))],
        ];
    }

    /**
     * Restaurant permissions that may be placed in a custom role.
     *
     * @return list<string>
     */
    public static function assignableTenantPermissions(): array
    {
        return array_values(array_diff(array_keys(self::tenantPermissions()), self::OWNER_ONLY));
    }

    public static function scopeOf(string $code): ?PermissionScope
    {
        return match (true) {
            array_key_exists($code, self::platformPermissions()) => PermissionScope::Platform,
            array_key_exists($code, self::tenantPermissions()) => PermissionScope::Tenant,
            default => null,
        };
    }
}
