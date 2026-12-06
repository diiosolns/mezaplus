<?php

namespace Tests\Unit;

use App\Enums\Access\PermissionScope;
use App\Enums\Tenancy\TenantStatus;
use App\Support\Access\PermissionCatalog;
use App\Support\Tenancy\TenantSlug;
use Tests\TestCase;

class TenancyRulesTest extends TestCase
{
    public function test_tenant_status_transitions(): void
    {
        $this->assertTrue(TenantStatus::Pending->canTransitionTo(TenantStatus::Active));
        $this->assertTrue(TenantStatus::Pending->canTransitionTo(TenantStatus::Archived));
        $this->assertFalse(TenantStatus::Pending->canTransitionTo(TenantStatus::Suspended));
        $this->assertTrue(TenantStatus::Active->canTransitionTo(TenantStatus::Suspended));
        $this->assertTrue(TenantStatus::Suspended->canTransitionTo(TenantStatus::Active));
        $this->assertFalse(TenantStatus::Active->canTransitionTo(TenantStatus::Pending));
        $this->assertSame([], TenantStatus::Archived->allowedTransitions());

        $this->assertTrue(TenantStatus::Active->allowsWorkspace());
        $this->assertFalse(TenantStatus::Pending->allowsWorkspace());
        $this->assertTrue(TenantStatus::Pending->allowsSetup());
        $this->assertFalse(TenantStatus::Suspended->allowsSetup());
    }

    public function test_slug_rules(): void
    {
        foreach (['mama-asha', 'abc', 'cafe-24', str_repeat('a', 50)] as $ok) {
            $this->assertTrue(TenantSlug::isWellFormed($ok), $ok);
        }
        foreach (['ab', '-abc', 'abc-', 'a--b', 'Mama', 'mama asha', 'mamá', str_repeat('a', 51), '../x', ''] as $bad) {
            $this->assertFalse(TenantSlug::isWellFormed($bad), $bad);
        }
        foreach (['platform', 'app', 'r', 'q', 'login', 'register', 'livewire', 'up'] as $reserved) {
            $this->assertTrue(TenantSlug::isReserved($reserved), $reserved);
        }
    }

    public function test_permission_catalogue_is_consistent(): void
    {
        $platform = array_keys(PermissionCatalog::platformPermissions());
        $tenant = array_keys(PermissionCatalog::tenantPermissions());

        $this->assertSame([], array_intersect($platform, $tenant));
        foreach ($platform as $code) {
            $this->assertStringStartsWith('platform.', $code);
            $this->assertSame(PermissionScope::Platform, PermissionCatalog::scopeOf($code));
        }
        foreach ($tenant as $code) {
            $this->assertMatchesRegularExpression('/^[a-z_]+\.[a-z_]+$/', $code);
            $this->assertSame(PermissionScope::Tenant, PermissionCatalog::scopeOf($code));
        }
        $this->assertNull(PermissionCatalog::scopeOf('anything.else'));

        // SRS §08 roles exist and only reference catalogue codes.
        $this->assertSame(['owner', 'administrator', 'support'], array_keys(PermissionCatalog::platformRoles()));
        $this->assertSame(
            ['owner', 'manager', 'branch_manager', 'menu_manager', 'marketing_manager', 'waiter', 'cashier', 'analyst', 'read_only'],
            array_keys(PermissionCatalog::tenantRoles()),
        );
        foreach (PermissionCatalog::platformRoles() as $role) {
            $this->assertSame([], array_diff($role['permissions'], $platform));
        }
        foreach (PermissionCatalog::tenantRoles() as $role) {
            $this->assertSame([], array_diff($role['permissions'], $tenant));
        }
        $this->assertSame([], array_diff(['menus.publish', 'subscription.manage', 'audit_logs.view', 'qr_codes.download'], $tenant));
    }
}
