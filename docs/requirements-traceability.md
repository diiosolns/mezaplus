# Requirements traceability

SRS: *MezaPlus System Design & SRS* v1.0 (03 Dec 2026). Status values: **Done** (implemented and tested),
**Partial** (foundation in place, remainder scheduled), **Pending** (later phase), **N/A**.

| SRS § | Requirement | Implementation | Tests | Status |
|---|---|---|---|---|
| 01 | Localization EN/SW, TZS, Africa/Dar_es_Salaam | `SetLocale`, `lang/sw.json`, `lang/{en,sw}/*`, `config/restaurant.php`, `Money`, `DisplayTime` | `LocaleTest`, `MarketingPagesTest` (sw), `TranslationCoverageTest`, `MoneyTest`, `DisplayTimeTest` | Done |
| 01 | Scope exclusions (no ordering/POS/payments/reservations) | Not built; stated on Features/FAQ pages | `MarketingPagesTest` | Done |
| 01 | Tenant isolation, mobile-first | `BelongsToTenant`/`TenantScope` (fail closed), tenant middleware, mobile layouts | `TenantIsolationTest`, `TenantLivewireTest`, `TenantJobContextTest`, Playwright mobile screenshots | Done (for Phase 02 data; each later module adds its own isolation tests) |
| 02 | Modular monolith, shared DB, path tenancy | `/app/{tenant}` via `ResolveTenant`, `TenantContext`, ADR-0011 | `TenantIsolationTest`, `SecurityBoundaryTest` | Done (`/r/{tenant}` Phase 07) |
| 02 | Platform boundary (separate permissions) | platform roles in `platform_user_roles`, `PlatformAccessService`, `Gate::before` (ADR-0010) | `PlatformAccessTest`, `TenantAccessTest` (no inheritance either way), `PlatformRoleCommandsTest` | Done |
| 02 | Middleware SetLocale, TrackRequestContext, EnsurePlatformUser | `app/Http/Middleware/*` | `LocaleTest`, `SecurityBoundaryTest`, `PlatformAccessTest` | Done |
| 02 | ResolveTenant, EnsureTenantActive, EnsureTenantMembership | `app/Http/Middleware/*` (order resolve → membership → active, ADR-0011) | `TenantIsolationTest`, `TenantAccessTest`, `MembershipSwitchingTest` | Done |
| 02 | EnsureBranchAccess, EnsurePermission | `tenant.branch`, `tenant.permission:` (also Livewire persistent middleware) | `BranchAccessTest`, `RoleCapabilitiesTest`, `PrivilegeEscalationTest` | Done |
| 02 | EnsureSubscriptionActive, EnsureFeatureEnabled | `subscription.active`, `feature:` (also Livewire persistent middleware), ADR-0014 | `SubscriptionLifecycleTest`, `QuotaAndFeatureTest`, `BillingAuthorizationTest` | Done |
| 02 | ResolveCustomerSession | — | — | Pending (07/09) |
| 02 | Explicit tenant context for jobs, cache, Livewire; cleared in workers | `Jobs\Concerns\TenantAware`, `WithTenantContext`, `TenantCache`, `Livewire\Concerns\TenantAware`, `TrackRequestContext` | `TenantJobContextTest`, `TenantLivewireTest` | Done (exports Phase 11) |
| 03 | Platform settings (contact details) | `platform_settings`, `PlatformSettingsService`, `/platform/settings`, `mezaplus:platform:contact` | `ContactSettingsTest`, `PlatformSettingsServiceTest`, `CommandsTest` | Done (other platform ops pending) |
| 03 | Restaurant onboarding (self-service and platform-created), atomic | `/register`, `TenantRegistrationService`, `TenantRegistered` after commit (ADR-0012); plan choice and trial/paid start (ADR-0014) | `OnboardingTest`, `OnboardingAtomicityTest`, `OnboardingPlanTest` | Done |
| 03 | Tenant administration: approve/activate/suspend/archive, list, create | `/platform/tenants`, `TenantTable`, `TenantStatusService` (row lock) | `TenantManagementTest`, `TenantStatusConcurrencyTest` | Done |
| 03 | Membership switching | `/account/restaurants`, switcher, session key | `MembershipSwitchingTest` | Done |
| 03 | Employee management: invite, add, edit, deactivate/reactivate, assign roles and branches | `EmployeeService`, `/app/{tenant}/employees`, `EmployeeTable`, `InvitationTable`, invitation pages (ADR-0013) | `EmployeeInvitationTest`, `EmployeeManagementTest`, `AccessConcurrencyTest` | Done (phone-only staff deferred) |
| 03 | Custom roles, no privilege escalation, ownership transfer, last-owner protection | `RoleService`, `AccessAuthority`, policies, `transferOwnership` (tenant row lock) | `PrivilegeEscalationTest`, `OwnershipTransferTest`, `AccessConcurrencyTest` | Done (owner MFA Phase 12) |
| 03 | Branch management: details, location, hours (overnight, exceptions), tables | `BranchService` (latitude/longitude, delete blocked with tables), `BranchHoursService`, `TableService`, `/branches/{branch}/hours`, `/branches/{branch}/tables` (ADR-0015) | `BranchAccessTest`, `BranchHoursTest`, `TableManagementTest`, `RestaurantConcurrencyTest` | Done (public opening hours shown in Phase 07) |
| 03 | Restaurant profile, contacts, social links, timezone | `RestaurantProfileService`, `/settings` (ADR-0015) | `BrandingAndProfileTest`, `RestaurantSetupTest` | Done |
| 03 | Branding: logo, cover, colours, theme, layout, font; advanced branding by plan | `BrandingService`, Livewire `BrandingEditor` (live preview), `MediaService`, `PublicBranding` DTO (ADR-0015) | `BrandingAndProfileTest`, `MediaUploadTest` | Done (public rendering Phase 07) |
| 03 | Onboarding progress and publish readiness | `PublishReadinessService` (extendable), `SetupChecklist`, `/setup` | `RestaurantSetupTest`, `OnboardingTest` | Done ("menu has items" added in Phase 06) |
| 03 | Platform user management (view, suspend, platform roles) | `/platform/users`, `PlatformUserService`, `UserPolicy` | `PlatformUsersTest` | Done |
| 03 | Subscription plans and plan builder (platform) | `/platform/plans`, `SubscriptionPlanBuilder`, `PlanCatalogService`, `BillingCatalogSeeder` | `PlanChangeTest`, `BillingAuthorizationTest`, `TenancySchemaTest` | Done |
| 03 | Subscription lifecycle: trial, active, grace, restricted, renew, cancel/resume, upgrade/downgrade | `SubscriptionService`, `ProcessSubscriptionsJob`, `/app/{tenant}/subscription` | `SubscriptionLifecycleTest`, `PlanChangeTest` | Done |
| 03 | Invoices and manual payments (notice → confirm/reject; platform record) | `InvoiceService`, `PaymentService`, `/platform/invoices`, `/platform/payments` | `InvoicePaymentTest`, `BillingConcurrencyTest` | Done (gateway pending owner approval) |
| 03 | Plan limits and feature access | `FeatureAccessService::reserve()` in `BranchService`, `EmployeeService` | `QuotaAndFeatureTest`, `BillingConcurrencyTest` | Done (menu/QR/campaign counters register in Phases 06–08) |
| 03 | Menus, engagement | — | — | Pending (06–11) |
| 07.1 | `platform_settings` | migration 000100 | `SchemaAndSeedingTest` | Done |
| 07.1 | `tenants`, `tenant_settings` | migrations 100100, 100200 | `TenancySchemaTest` | Done |
| 07.2 | `users` | migration 000000 | `SchemaAndSeedingTest` | Done |
| 07.2 | `tenant_memberships`, `roles`, `permissions`, `role_permissions`, `membership_roles`, `platform_user_roles` | migrations 100300–100600, `AccessCatalogSeeder` | `TenancySchemaTest`, `TenantAccessTest` | Done |
| 07.2 | `employee_profiles`, `employee_invitations`, `membership_branches` (+ membership/role columns) | migrations 2026_12_07_100100–100500 | `AccessSchemaTest` | Done |
| 07.3 | `branches` | migration 100700 (Phase 05 uses the existing address, latitude/longitude, phone columns) | `TenancySchemaTest`, `OnboardingTest`, `RestaurantSetupTest` | Done |
| 07.3 | `restaurant_profiles`, `restaurant_branding`, `restaurant_social_links`, `media_assets` | migrations 2026_12_09_100100–100200 (`logo_media_id`/`cover_media_id` instead of paths, ADR-0015) | `BrandingAndProfileTest`, `MediaUploadTest` | Done |
| 07.3 | `branch_hours`, `branch_hour_exceptions`, `restaurant_tables` | migrations 2026_12_09_100300–100400 | `BranchHoursTest`, `TableManagementTest`, `RestaurantConcurrencyTest` | Done |
| 07.1 | `subscription_plans`, `subscription_plan_prices`, `features`, `plan_features` | migration 2026_12_08_100100, `BillingCatalogSeeder` | `TenancySchemaTest`, `PlanChangeTest` | Done |
| 07.1 | `tenant_subscriptions` | migration 2026_12_08_100200 | `SubscriptionLifecycleTest` | Done |
| 07.1 | `invoices`, `invoice_items`, `payments` | migrations 2026_12_08_100300–100400 | `InvoicePaymentTest`, `BillingConcurrencyTest` | Done |
| 07.4 | `menus` (draft prerequisite) | migration 100800 | `OnboardingTest` | Partial (Phase 06) |
| 07.8 | `activity_logs` | migration 100900, `AuditService` | `TenantManagementTest`, `PlatformRoleCommandsTest` | Done (foundation) |
| 07.8 | jobs / failed_jobs / sessions | Laravel migrations | `SchemaAndSeedingTest` | Done |
| 07 | Conventions (InnoDB, utf8mb4, BIGINT, ULID, short indexes, UTC) | all migrations, `config/database.php` | `SchemaAndSeedingTest` | Done |
| 08 | Permission catalogue and system roles | `PermissionCatalog` (13 platform + 47 tenant codes, 3 platform + 9 restaurant roles), `AccessCatalogSeeder`, custom roles | `TenancyRulesTest`, `TenantAccessTest`, `RoleCapabilitiesTest` | Done |
| 09.1 | Platform routes prefix `/platform`, names `platform.*` | `routes/platform.php` (dashboard, settings, tenants, users, plans, subscriptions, invoices, payments) | `SecurityBoundaryTest`, `TenantManagementTest`, `BillingAuthorizationTest` | Done for Phases 01–04 |
| 09.2 | Tenant routes `/app/{tenant}` | `routes/tenant.php` (home, dashboard, employees, roles, branches, hours, tables, settings, branding, setup, media, subscription) | `TenantIsolationTest`, Phase 03 access tests | Partial (modules later) |
| 09.3 | Public routes `/q`, `/r/{tenant}` | `routes/customer.php` (empty by design) | `SecurityBoundaryTest` | Pending |
| 09.4 | Directory structure | `app/*`, `config/*`, `lang/*`, `resources/views/{layouts,…}`, `routes/*`, `tests/*` | — | Done (structure) |
| 10 | Typed services/DTOs, events after commit, thin controllers/Livewire | Phase 01 services plus `TenantRegistrationService`, `TenantStatusService`, `TenantResolver`, `AuditService`, `TenantRegistrationData`, `TenantRegistered`/`TenantStatusChanged`; Phase 03 `EmployeeService`, `RoleService`, `BranchService`, `PlatformUserService`, `AccessAuthority`, DTOs, `EmployeeInvited`/`EmployeeAccessChanged`; Phase 04 `SubscriptionService`, `FeatureAccessService`, `InvoiceService`, `PaymentService`, `PlanCatalogService`, `PlanChangeResult`, `SubscriptionChanged`/`SubscriptionExpired`; Phase 05 `MediaService`, `RestaurantProfileService`, `BrandingService`, `BranchHoursService`, `TableService`, `PublishReadinessService`, `PublicBranding`/`PublishReadiness` DTOs | `OnboardingTest`, `TenantManagementTest`, Phase 03 access tests | Done (pattern) |
| 10.3 | Livewire components | Account (3), Platform `ContactSettings`, `TenantTable`, `UserTable`, Tenant `SetupChecklist`, `EmployeeTable`, `InvitationTable`, Platform `SubscriptionPlanBuilder`, Tenant `BrandingEditor`, Marketing `InquiryForm` | `TenantLivewireTest`, `TenantManagementTest`, … | Partial (domain components later) |
| 11 | Marketing website (home, features, pricing, registration, demo, FAQ, contact) | `marketing/*`, `onboarding/register` | `MarketingPagesTest`, `InquiryFormTest`, `OnboardingTest` | Done |
| 11 | Platform / tenant / customer layouts | `layouts/*` | `PlatformAccessTest`, `ProfileTest`, `ErrorPagesTest` (customer area) | Done (shells) |
| 11 | UI standards: Tabler/Bootstrap 5, validation, empty states, light/dark, dynamic nav | layouts, `NavigationBuilder`, theme switcher | `ThemeTest`, screenshots | Done (foundation) |
| 11.3 | Proposed plans | `config/features.php` → database plans; `/pricing` reads live public plans, labelled proposed | `MarketingPagesTest`, `PlanChangeTest` | Done (prices unvalidated, owner decision open) |
| 12 | Registration abuse controls (rate limit, honeypot, reserved slugs, verified email) | `throttle:registration`, `RegisterRestaurantRequest`, `TenantSlug` | `OnboardingTest`, `TenancyRulesTest` | Done |
| 12 | Access control: least privilege, hashed single-use invitation tokens, audit of access changes, rate limits | ADR-0013, `throttle:invitations`, `throttle:invitation-accept`, `AuditService` | `EmployeeInvitationTest`, `PrivilegeEscalationTest`, `OwnershipTransferTest` | Done |
| 12 | Safe uploads: real type check, size/pixel limits, re-encode (metadata and payloads dropped), private tenant-separated storage, authorised serving, never executed | `MediaService`, `config/media.php`, `MediaController`, `throttle:uploads` (ADR-0015) | `MediaUploadTest` | Done |
| 12 | Billing integrity: row locks, unique references, idempotency keys, audit, throttle:billing | `PaymentService`, `SubscriptionService`, ADR-0014 | `BillingConcurrencyTest`, `InvoicePaymentTest` | Done |
| 12 | Authentication: throttling, secure sessions | `AuthenticationService`, rate limiters, session config | `LoginTest`, `PasswordResetTest`, `EmailVerificationTest`, `ProfileTest` | Done |
| 12 | Web security: HTTPS, CSRF, escaped output, parameterised queries | Laravel CSRF, Blade escaping, Eloquent, `SecurityHeaders`, HSTS option | `SecurityBoundaryTest`, `ErrorPagesTest` | Done (CSP pending) |
| 12 | Privacy/data minimisation | inquiries store no IP; no national IDs | `InquiryFormTest` | Partial |
| 12 | Reliability (backups, monitoring) | request IDs in logs | — | Pending (Phase 12) |
| 13 | Runtime PHP 8.3/8.4, MySQL/MariaDB InnoDB, DB cache/session/queue | `.env.example`, `config/*` (Laravel 13, ADR-0001) | CI matrix | Done |
| 13 | Environment & custom config | `.env.example`, `config/restaurant.php` | `DisplayTimeTest` | Done |
| 13 | Deployment commands, ProductionSeeder | `docs/deployment.md`, `ProductionSeeder` | `SchemaAndSeedingTest`, CI fresh install | Done |
| 13 | Scheduled jobs | `routes/console.php`: `ProcessSubscriptionsJob` hourly, `SendSubscriptionRemindersJob` daily | `SubscriptionLifecycleTest` | Done for billing (later phases add theirs) |
| 14 | Acceptance: both languages, mobile rendering, migrations on target engine | tests + CI + screenshots | as above | Partial (hosting verification at deployment) |
| 16 | Phase-by-phase delivery, documentation, no placeholders for critical operations | `docs/*` | — | Done for Phases 01–04 |
