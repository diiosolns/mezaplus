# Permissions

SRS §08: platform roles (Owner, Administrator, Support), restaurant roles and a `module.action` permission catalogue.
Single source of truth: `App\Support\Access\PermissionCatalog`, seeded by `AccessCatalogSeeder` (part of
`ProductionSeeder`, idempotent). Decisions: [ADR-0010](decisions/ADR-0010-platform-roles.md),
[ADR-0011](decisions/ADR-0011-tenancy-model.md).

## How a check is decided
`Gate::before` sends every catalogue code to the service of its scope; anything else falls through to explicit gates
and policies.

| Scope | Service | Granted when | Fails closed when |
|---|---|---|---|
| `platform.*` | `PlatformAccessService::can()` | Active, email-verified user with a platform role (`platform_user_roles`) whose role holds the code | Unknown or tenant code, inactive/unverified user, no role |
| tenant (`dashboard.view`, `menus.publish`, …) | `TenantAccessService::can()` | Active user with an **active membership of the tenant in context** (or the tenant passed explicitly); the owner membership holds every tenant code; other members via `membership_roles` → system role (or the tenant's own custom role, Phase 03) | No tenant context, unknown or platform code, inactive user/membership, other tenant |

Platform roles never grant restaurant permissions, and restaurant memberships never grant platform permissions
(tested in `PlatformAccessTest`, `TenantAccessTest`). Platform users who are not members get **404** on `/app/{tenant}`.

## Platform permissions
| Code | Owner | Administrator | Support | Enforced at |
|---|---|---|---|---|
| `platform.access` | ✓ | ✓ | ✓ | `platform` middleware on every `/platform/*` route; navigation |
| `platform.tenants.view` | ✓ | ✓ | ✓ | `TenantController@index/show`, `TenantTable` (every request, `boot()`) |
| `platform.tenants.create` | ✓ | ✓ | — | `TenantController@create`, `StoreTenantRequest::authorize()` |
| `platform.tenants.status` | ✓ | ✓ | — | `UpdateTenantStatusRequest::authorize()`; status form hidden otherwise |
| `platform.settings.manage` | ✓ | — | — | `SettingsController`, `ContactSettings::mount()` and `save()` |
| `platform.audit.view` | ✓ | ✓ | — | catalogue only (audit log screen pending) |

Management: `php artisan mezaplus:create-platform-admin [--role=owner|administrator|support]`,
`php artisan mezaplus:platform:role grant|revoke <email> <role>`. Grants and revocations are written to `activity_logs`. Revoking the last Owner is refused (row-locked check).

## Tenant permission catalogue (SRS §08) — 47 codes
dashboard.view · branches.view/create/update/delete · employees.view/create/update/deactivate · roles.view/manage ·
menus.view/create/update/publish/delete · qr_codes.view/create/update/download/deactivate ·
campaigns.view/create/update/publish/pause · coupons.view/validate/redeem/reverse ·
loyalty.view/configure/award/adjust/redeem · customers.view/manage/export · feedback.view/respond ·
reports.view/export · branding.manage · settings.manage · subscription.view/manage · audit_logs.view

## System restaurant roles
Following the SRS §08 capability matrix. Roles the matrix does not detail use the narrowest reasonable set;
restaurants define custom roles from Phase 03.

| Role (code) | Permissions |
|---|---|
| Owner (`owner`) | all 47 |
| Manager (`manager`) | all except `subscription.*` |
| Branch Manager (`branch_manager`) | dashboard, branches/employees/menus/qr/campaigns view, menus.update, coupons view/validate/redeem, loyalty view/award/redeem, customers/feedback/reports view, feedback.respond |
| Menu Manager (`menu_manager`) | dashboard.view, menus.* |
| Marketing Manager (`marketing_manager`) | dashboard.view, qr_codes.*, campaigns.*, loyalty.view/configure, customers.view, reports.view |
| Waiter (`waiter`) | dashboard.view, coupons.view/validate |
| Cashier (`cashier`) | dashboard.view, coupons.view/validate/redeem, loyalty.view/award/redeem |
| Analyst (`analyst`) | dashboard.view, reports.view/export, customers.view, feedback.view |
| Read Only (`read_only`) | every `*.view` except subscription and audit logs |

System roles are defined in code and re-synchronised by the seeder; they are not editable in the application.

## Enforced in Phase 02
| Where | Check |
|---|---|
| `/app/{tenant}/dashboard` | `tenant.membership` (404 for non-members), `tenant.active:setup`, `can:dashboard.view` |
| `Tenant\SetupChecklist` | `mount()`: `dashboard.view`; `dismiss()`/`restore()`: `settings.manage`; tenant/membership/status re-checked on every request |
| `/account/restaurants/{tenant}/switch` | active membership required (404 otherwise) |
| `/register` | `tenancy.registration.enabled`; guests vs signed-in users (a signed-in user can only register for themselves) |

## Conventions for later phases
- Check on **every** controller action, Livewire action and API endpoint, not only in navigation.
- Navigation items declare an `ability` in `config/navigation.php`; hidden items are still enforced server-side.
- New permission codes go into `PermissionCatalog` (and `docs/permissions.md`); the seeder adds them.

## Pending
Employee invitations, custom roles, branch restrictions (`membership_branches`, `EnsureBranchAccess`,
`EnsurePermission`) — Phase 03. Subscription feature checks — Phase 04.
