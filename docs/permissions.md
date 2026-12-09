# Permissions

SRS §08: platform roles (Owner, Administrator, Support), restaurant roles and a `module.action` permission catalogue.
Single source of truth: `App\Support\Access\PermissionCatalog`, seeded by `AccessCatalogSeeder` (part of
`ProductionSeeder`, idempotent). Decisions: [ADR-0010](decisions/ADR-0010-platform-roles.md),
[ADR-0011](decisions/ADR-0011-tenancy-model.md), [ADR-0013](decisions/ADR-0013-access-model-and-invitations.md),
[ADR-0014](decisions/ADR-0014-subscriptions-billing-and-features.md).

## How a check is decided
`Gate::before` sends every catalogue code to the service of its scope; anything else falls through to explicit gates
and policies.

| Scope | Service | Granted when | Fails closed when |
|---|---|---|---|
| `platform.*` | `PlatformAccessService::can()` | Active, email-verified user with a platform role (`platform_user_roles`) whose role holds the code | Unknown or tenant code, inactive/unverified user, no role |
| tenant (`dashboard.view`, `menus.publish`, …) | `TenantAccessService::can()` | Active user with an **active membership of the tenant in context** (or the tenant passed explicitly); the owner membership holds every tenant code; other members via `membership_roles` → system role or the restaurant's own custom role. With a branch: the branch must also be in the member's scope (`branch_scope = all`, or listed in `membership_branches`) | No tenant context, unknown or platform code, inactive user/membership, other tenant, branch outside scope |

Platform roles never grant restaurant permissions, and restaurant memberships never grant platform permissions
(tested in `PlatformAccessTest`, `TenantAccessTest`). Platform users who are not members get **404** on `/app/{tenant}`.

## Platform permissions
| Code | Owner | Administrator | Support | Enforced at |
|---|---|---|---|---|
| `platform.access` | ✓ | ✓ | ✓ | `platform` middleware on every `/platform/*` route; navigation |
| `platform.tenants.view` | ✓ | ✓ | ✓ | `TenantController@index/show`, `TenantTable` (every request, `boot()`) |
| `platform.tenants.create` | ✓ | ✓ | — | `TenantController@create`, `StoreTenantRequest::authorize()` |
| `platform.tenants.status` | ✓ | ✓ | — | `UpdateTenantStatusRequest::authorize()`; status form hidden otherwise |
| `platform.users.view` | ✓ | ✓ | ✓ | `UserController@index/show`, `Platform\UserTable` |
| `platform.users.manage` | ✓ | ✓ | — | `UserPolicy::changeStatus` (suspend/reactivate; never self or a platform Owner) |
| `platform.roles.manage` | ✓ | — | — | `UserPolicy::manageRoles` (grant/revoke platform roles in the UI) |
| `platform.settings.manage` | ✓ | — | — | `SettingsController`, `ContactSettings::mount()` and `save()` |
| `platform.audit.view` | ✓ | ✓ | — | catalogue only (audit log screen pending) |
| `platform.plans.view` | ✓ | ✓ | ✓ | `PlanController@index/edit`, `SubscriptionPlanBuilder::mount()` (Phase 04) |
| `platform.plans.manage` | ✓ | — | — | `PlanController@create`, `SubscriptionPlanBuilder::save()` (re-checked on every save) |
| `platform.billing.view` | ✓ | ✓ | ✓ | `BillingController` subscription/invoice/payment lists and detail pages |
| `platform.billing.manage` | ✓ | ✓ | — | record/confirm/reject payments, void invoices, change plan, extend, issue renewal (`BillingController`) |

Management: `php artisan mezaplus:create-platform-admin [--role=owner|administrator|support]`,
`php artisan mezaplus:platform:role grant|revoke <email> <role>`, or **Platform → Users** (Owner only). Grants and revocations are written to `activity_logs`. Revoking the last Owner is refused (row-locked check).

## Tenant permission catalogue (SRS §08) — 48 codes
dashboard.view · branches.view/create/update/delete · employees.view/create/update/deactivate · roles.view/manage ·
menus.view/create/update/publish/delete · qr_codes.view/create/update/download/deactivate ·
campaigns.view/create/update/publish/pause · coupons.view/validate/redeem/reverse ·
loyalty.view/configure/award/adjust/redeem · customers.view/manage/export · feedback.view/respond ·
reports.view/export · branding.manage · settings.manage · subscription.view/manage · audit_logs.view ·
visits.record (Phase 09 addition, ADR-0019 §11)

## System restaurant roles
Following the SRS §08 capability matrix. Roles the matrix does not detail use the narrowest reasonable set.
Every row below is asserted permission-by-permission and screen-by-screen in `RoleCapabilitiesTest`.

| Role (code) | Permissions |
|---|---|
| Owner (`owner`) | all 48 |
| Manager (`manager`) | all except `subscription.*` |
| Branch Manager (`branch_manager`) | dashboard, branches/employees/menus/qr/campaigns view, menus.update, coupons view/validate/redeem, loyalty view/award/redeem, customers/feedback/reports view, visits.record, feedback.respond |
| Menu Manager (`menu_manager`) | dashboard.view, menus.* |
| Marketing Manager (`marketing_manager`) | dashboard.view, qr_codes.*, campaigns.*, loyalty.view/configure, customers.view, reports.view |
| Waiter (`waiter`) | dashboard.view, coupons.view/validate |
| Cashier (`cashier`) | dashboard.view, coupons.view/validate/redeem, loyalty.view/award/redeem, visits.record |
| Analyst (`analyst`) | dashboard.view, reports.view/export, customers.view, feedback.view |
| Read Only (`read_only`) | every `*.view` except subscription and audit logs |

System roles are defined in code and re-synchronised by the seeder; they are read-only in the application but can be
**cloned** into a custom role.

**Owner-only:** `subscription.manage` (`PermissionCatalog::OWNER_ONLY`) is held only by the owner membership and can
never be put in a custom role.

**Billing on the restaurant side (Phase 04, ADR-0014):**
- `subscription.view` covers seeing the subscription page and invoices, and sending payment notices. Among the system roles only the Owner has it. Managers do not, because the SRS §08 matrix excludes them, but a custom role may grant it.
- `subscription.manage` covers choosing a plan, renewing and cancelling (owner only).

## Custom roles and no privilege escalation (Phase 03, ADR-0013)
- Restaurants create custom roles (`roles.manage`) from permissions **the editor holds**; owner-only codes excluded.
- An actor assigns only roles whose permissions ⊆ their own, and only branches within their own scope (`all` only if
  they have `all`). The Owner role is never assignable; ownership moves only by transfer.
- An actor manages (edits access/details, deactivates) only members whose permissions and branches ⊆ theirs; never
  the owner, never themselves.
- Creating/deleting branches and changing the primary branch need an all-branch member.
- Enforced by `AccessAuthority` in the services **and** the policies; tested in `PrivilegeEscalationTest`.

## Enforced in Phase 02
| Where | Check |
|---|---|
| `/app/{tenant}/dashboard` | `tenant.membership` (404 for non-members), `tenant.active:setup`, `can:dashboard.view` |
| `Tenant\SetupChecklist` | `mount()`: `dashboard.view`; `dismiss()`/`restore()`: `settings.manage`; tenant/membership/status re-checked on every request |
| `/account/restaurants/{tenant}/switch` | active membership required (404 otherwise) |
| `/register` | `tenancy.registration.enabled`; guests vs signed-in users (a signed-in user can only register for themselves) |

## Enforced in Phase 03
| Where | Check |
|---|---|
| `/app/{tenant}/employees*` | `tenant.permission:employees.view/create/update/deactivate` + `TenantMembershipPolicy` (authority over the target) |
| ownership transfer | owner membership only (`transferOwnershipTo`), password + typed slug, `throttle:auth` |
| `/app/{tenant}/roles*` | `tenant.permission:roles.view/manage` + `RolePolicy` (custom roles of this restaurant only; editor's permissions) |
| `/app/{tenant}/branches*` | `tenant.permission:branches.*` + `tenant.branch` + `BranchPolicy` |
| `EmployeeTable`, `InvitationTable` | `mount()`/`render()` `viewAny`; every action re-authorizes against the record |
| `/platform/users*` | `platform.users.view/manage`, `platform.roles.manage` via `UserPolicy` |

## Enforced in Phase 04
| Where | Check |
|---|---|
| `/app/{tenant}/subscription*` | `tenant.permission:subscription.view` (page, invoices, payment notices) or `subscription.manage` (plan, renew, cancel, resume); invoices bind inside the tenant (another restaurant's → 404) |
| workspace modules | `subscription.active` (`EnsureSubscriptionActive`): restricted → redirect to the subscription page or dashboard; Livewire/JSON → 403; recovery routes exempt (docs/routes.md ✱) |
| feature-gated modules | `feature:<code>` (`EnsureFeatureEnabled`) → 403 when the plan lacks the feature; navigation items may declare `feature` |
| adding branches/employees/invitations, reactivation | `FeatureAccessService::reserve()` in the service transaction (tenant row lock): `QuotaExceeded` / `SubscriptionRestricted` |
| `/platform/plans*` | `platform.plans.view` / `platform.plans.manage` |
| `/platform/subscriptions*`, `/platform/invoices*`, `/platform/payments*` | `platform.billing.view` / `platform.billing.manage` |
| `/platform/settings/billing` | `platform.settings.manage` |

## Enforced in Phase 05
No new permission codes (ADR-0015); existing codes now guard real screens.

| Where | Check |
|---|---|
| `/settings*` (profile, contacts, timezone, social links), `/setup` link in navigation | `settings.manage` (owner, manager) |
| `/branding*` (logo, cover, colours, theme, layout, font) and every `BrandingEditor` action | `branding.manage` (owner, manager); the Livewire component re-checks the permission and the tenant on every request |
| secondary colour, layout, font | plan feature `branding.advanced` (`BrandingService::advancedEnabled()`); refused in the service otherwise |
| `/branches/{branch}/hours*` | `branches.update` + `tenant.branch` (branch-scoped members only for their branches) |
| `/branches/{branch}/tables` (list) | `branches.view` + `tenant.branch` |
| table create, range, edit, status, delete | `branches.update` + `tenant.branch` |
| `/media/{media}` | membership of the restaurant (bound inside the tenant; another restaurant's image → 404) |
| `/setup` | `dashboard.view` |

Tables have no plan limit. Branch creation keeps its `branches.limit` reservation.

## Enforced in Phase 06
No new permission codes (ADR-0016). `MenuPolicy` / `MenuItemPolicy` add **all-branch scope** to every change: the menu
is shared by all branches, so members limited to some branches can view menus and set branch availability only.

| Where | Check |
|---|---|
| `/menus`, `/menus/{menu}`, `/menus/{menu}/preview`, `/menu-items`, `/modifier-groups` (read) | `menus.view` |
| create a menu, an item, duplicate an item | `menus.create` + all-branch scope |
| menu details, branches, schedule, order; categories (`CategorySorter`); item placement (`MenuBuilder`); items (`MenuItemForm`), photos, status; modifier groups; dietary tags | `menus.update` + all-branch scope; every Livewire action re-checks |
| publish, unpublish, archive, restore | `menus.publish` + all-branch scope |
| delete a menu or an archived item | `menus.delete` + all-branch scope |
| branch prices and sold-out switches (`/menu-availability`, `AvailabilityManager`) | `menus.update` **for that branch** (`MenuPolicy::setBranchAvailability`, `TenantAccessService::can(…, branch:)`); the branch list shows only the member's branches and a branch outside the scope is 403 |
| menu items | plan limit `menu_items.limit` (non-archived items; reserved on create, duplicate, restore) |

System roles: Owner and Manager have all `menus.*`; Menu Manager has all `menus.*`; Branch Manager has `menus.view`
and `menus.update` (usually limited to their branches, so availability only).

## Enforced in Phase 07
No new permission codes (ADR-0017); the existing `qr_codes.*` codes now guard real screens. `QrCodePolicy` adds the
branch: a branch or table code belongs to its branch; a restaurant-wide code needs **all-branch scope**.

| Where | Check |
|---|---|
| `/qr-codes` (list, filters) | `qr_codes.view`; members limited to some branches see only their branches' codes |
| create (`QRCodeGenerator`), codes for every table | `qr_codes.create` for that branch (restaurant codes: all-branch scope); the Livewire component re-checks on save |
| edit name and design | `qr_codes.update` for the code's branch |
| download PNG/SVG/PDF, branch sheet | `qr_codes.download` for the code's branch (`tenant.branch` on the sheet route) |
| deactivate and reactivate | `qr_codes.deactivate` for the code's branch |
| QR codes | plan limit `qr_codes.limit` (active codes; reserved on create, bulk create and reactivate) |
| another restaurant's code | 404 (bound inside the tenant) |
| customer portal (`/q`, `/r`) | anonymous; published content only (`MenuAvailabilityService`), active restaurants only |

System roles: Owner and Manager have all `qr_codes.*`; Marketing Manager has all `qr_codes.*`; Branch Manager and
Read Only have `qr_codes.view`; Waiter, Cashier, Menu Manager and Analyst have none.

## Enforced in Phase 08
No new permission codes (ADR-0018); the existing `campaigns.*` and `coupons.*` codes now guard real screens.

| Action | Requirement |
|---|---|
| `/campaigns` list and campaign page | `campaigns.view` (any branch scope); plan feature `campaigns.enabled` |
| create (`CampaignBuilder`), edit, archive, banner | `campaigns.create` / `campaigns.update` **and all-branch scope** (`CampaignPolicy`); the Livewire component re-checks on save |
| publish | `campaigns.publish` and all-branch scope; plan limit `campaigns.limit` (scheduled, active and paused campaigns) |
| pause, resume, end | `campaigns.pause` and all-branch scope (resume re-checks the plan limit) |
| `/coupons` (Vouchers screen) | `coupons.view`; lists only the member's branches; needs `coupons.enabled`, or a restricted subscription with `redeem_issued_vouchers` |
| validate a voucher | `coupons.validate` at a branch that is in the member's branches **and** the campaign's branches |
| redeem a voucher | `coupons.redeem`, same branch rule |
| reverse a redemption | `coupons.reverse` for the redemption's branch; reason required; within 7 days |
| offer QR codes | `qr_codes.create` (restaurant-wide code: all-branch scope) and a campaign that has not ended |

System roles: Owner and Manager have everything above (Manager: not the subscription). Marketing Manager has all
`campaigns.*` but no `coupons.*`. Branch Manager has `campaigns.view` and `coupons.view/validate/redeem`. Cashier has
`coupons.view/validate/redeem`. Waiter has `coupons.view/validate` (validate only, cannot redeem). Menu Manager and
Analyst have none; Read Only has `campaigns.view` and `coupons.view`.

## Enforced in Phase 09
New permission code `visits.record` (ADR-0019 §11; added to existing installations by `ProductionSeeder`, which
synchronises system roles). The `customers.*` codes now guard real screens.

| Action | Requirement |
|---|---|
| `/customers` list and customer page | `customers.view`; contacts masked (`+2557•••••678`, `a•••@example.com`); visit lists only at the member's branches |
| full phone and email | `customers.manage` (`CustomerPolicy::viewContact`) |
| edit name and birthday, block, unblock, erase | `customers.manage` |
| download a customer's data | `customers.export` (audited `customer.exported`) |
| `/visits`, record a visit | `visits.record` at a branch in the member's branches (the service re-checks the branch) |
| find a customer by phone or email when recording | `customers.view` as well (otherwise the visit code only) |
| reverse a visit | `customers.manage` for the visit's branch; reason required; within 7 days |
| customer's own account, data, consent, deletion | the customer's own session at this restaurant (no staff permission involved) |

System roles: Owner and Manager have all of it. Branch Manager has `customers.view` and `visits.record`. Cashier has
`visits.record` (visit code only). Marketing Manager, Analyst and Read Only have `customers.view`. Waiter and Menu
Manager have none. No role except Owner and Manager has `customers.manage` or `customers.export`.

## Enforced in Phase 10
No new permission codes: the SRS §08 `loyalty.*` codes now guard real screens (ADR-0020). `LoyaltyProgramPolicy`
and the services check every action again, with the branch where one is involved.

| Action | Requirement |
|---|---|
| **Loyalty** overview, member page | `loyalty.view` (plan has points or stamps) |
| create, edit, activate, pause, resume, archive the programme; rewards, their images and status | `loyalty.configure` **and** all-branch scope (a programme spans branches) |
| award form (`/loyalty/award`): record the visit that earns | `loyalty.award` at the chosen branch (`visits.record` is not needed for this form) |
| `/visits` (Phase 09) recording a visit at a programme branch | `visits.record`; the visit earns automatically |
| check and redeem a reward voucher | `loyalty.redeem` at a programme branch in the staff member's branches; works while restricted |
| adjust a balance (credit or debit) | `loyalty.adjust`; reason 5–255 characters; at most 100,000 units; audited `loyalty.adjusted` |
| cancel (void) an unused reward voucher, reverse a redemption (within 7 days) | `loyalty.adjust`; reason required; audited |
| reverse a visit that earned | `customers.manage` (Phase 09); the earning is reversed with it, refused when the units are spent |
| customer joins, claims a reward, sees their voucher and history | the customer's own session at this restaurant |

System roles: Owner and Manager have all `loyalty.*` codes. Branch Manager and Cashier have `loyalty.view`,
`loyalty.award`, `loyalty.redeem`. Marketing Manager has `loyalty.view` and `loyalty.configure`. Read Only has
`loyalty.view`. Waiter, Menu Manager and Analyst have none. Only Owner and Manager have `loyalty.adjust`.

## Enforced in Phase 11
Six new **platform** codes (ADR-0021 §13); restaurant codes are unchanged, and `reports.*`, `feedback.*` and
`audit_logs.view` now guard real screens. The production seeder (`AccessCatalogSeeder`) syncs the role sets.

| Platform code | Owner | Administrator | Support | Guards |
|---|---|---|---|---|
| `platform.analytics.view` | ✓ | ✓ | – | platform **Analytics** and the dashboard figures |
| `platform.announcements.manage` | ✓ | ✓ | – | **Announcements** (create, edit, publish, archive) |
| `platform.support.view` | ✓ | ✓ | ✓ | **Support** list and tickets (each opening audited in the restaurant) |
| `platform.support.manage` | ✓ | ✓ | ✓ | reply, assign, priority, status |
| `platform.health.view` | ✓ | ✓ | ✓ | **Health** (scheduled tasks, backlog, failed jobs) |
| `platform.jobs.manage` | ✓ | – | – | retry or delete a failed job (audited) |
| `platform.audit.view` (Phase 02) | ✓ | ✓ | ✓ | platform **Audit log** |
| `platform.settings.manage` (Phase 01) | ✓ | – | – | **E-mail templates** |

| Restaurant action | Requirement |
|---|---|
| dashboard figures, **Reports** | `reports.view`; plan: last 90 days, more with `analytics.advanced`; branch-limited staff see their branches |
| branch comparison, staff activity, several branches, periods older than 90 days | `reports.view` and the plan feature `analytics.advanced` |
| export CSV/Excel/PDF, download a queued export | `reports.export` and the plan feature `reports.export`; download by the requester only |
| subscription history report | `reports.view` (export: `reports.export`) and `subscription.view` |
| **Feedback** inbox, open feedback | `feedback.view`, within branch scope |
| reply, hide, restore, archive feedback | `feedback.respond`, within branch scope; audited |
| review links, new-feedback e-mail switch | `settings.manage` |
| **Support**: read tickets | any active member (`dashboard.view`) |
| **Support**: open a ticket, reply | owner or `settings.manage` |
| **Audit log** | `audit_logs.view` (own restaurant only) |
| leave feedback on the portal | anyone; signed form token, same-site Origin, `throttle:feedback` |

System roles: Owner and Manager have `reports.view`, `reports.export`, `feedback.view`, `feedback.respond` and
`audit_logs.view`; Branch Manager `reports.view`, `feedback.view`, `feedback.respond`; Marketing Manager
`reports.view`; Analyst `reports.view`, `reports.export`, `feedback.view`; Read Only `reports.view` and
`feedback.view`.

## Enforced in Phase 12
No new permission codes. Two-step sign-in (ADR-0022 §1) adds checks on existing ones:

| Action | Requirement |
|---|---|
| set up, renew recovery codes, turn off two-step sign-in | the signed-in user, for their own account only; password confirmed within 15 minutes; turning off refused for platform users |
| open anything under `/platform` (and platform Livewire requests) | platform access **and** two-step sign-in turned on (`two-factor` middleware) |
| reset another user's two-step sign-in | `platform.users.manage`; not on yourself; resetting a platform owner needs a platform owner; reason required; audited `platform.user.two_factor_reset` |
| server command `mezaplus:two-factor:reset` | shell access to the server (last resort); reason required; audited as a system action |
| backups (`backup:*` commands) | shell access only; the health page shows status to `platform.health.view` |
| `/csp-report` | anyone (browsers); rate limited; only logged |

The cross-tenant sweep test (`CrossTenantSweepTest`) requests every workspace route with record parameters as
another restaurant's owner (54 requests, all 403/404) and the portal under another restaurant's address.

## Conventions for later phases
- Check on **every** controller action, Livewire action and API endpoint, not only in navigation.
- Use `tenant.permission:<code>` on routes and `tenant.branch` on routes with a branch parameter; pass the branch to
  `TenantAccessService::can()` in policies for branch-owned records.
- Navigation items declare an `ability` in `config/navigation.php`; hidden items are still enforced server-side.
- New permission codes go into `PermissionCatalog` (and `docs/permissions.md`); the seeder adds them.
- Workspace routes go in the `subscription.active` group unless they are needed to recover from a restriction.
- Anything counted by a plan limit calls `FeatureAccessService::reserve($tenant, '<code>.limit')` inside its transaction
  and registers a counter (`registerCounter`); plan-gated features use `feature:<code>` and `enabled()`.

## Pending
Nothing from the SRS. Owner MFA was delivered in Phase 12 (optional for restaurants, required for platform users).
