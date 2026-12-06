# Requirements traceability

SRS: *MezaPlus System Design & SRS* v1.0 (03 Dec 2026). Status values: **Done** (implemented and tested),
**Partial** (foundation in place, remainder scheduled), **Pending** (later phase), **N/A**.

| SRS § | Requirement | Implementation | Tests | Status |
|---|---|---|---|---|
| 01 | Localization EN/SW, TZS, Africa/Dar_es_Salaam | `SetLocale`, `lang/sw.json`, `lang/{en,sw}/*`, `config/restaurant.php`, `Money`, `DisplayTime` | `LocaleTest`, `MarketingPagesTest` (sw), `TranslationCoverageTest`, `MoneyTest`, `DisplayTimeTest` | Done |
| 01 | Scope exclusions (no ordering/POS/payments/reservations) | Not built; stated on Features/FAQ pages | `MarketingPagesTest` | Done |
| 01 | Tenant isolation, mobile-first | Mobile layouts; tenancy pending | Playwright mobile check (no overflow) | Partial (tenancy Phase 02) |
| 02 | Modular monolith, shared DB, path tenancy | Structure, route files, `bootstrap/app.php` | `SecurityBoundaryTest` | Partial |
| 02 | Platform boundary (separate permissions) | `platform` middleware, `platform.*` gates (ADR-0005) | `PlatformAccessTest`, `ContactSettingsTest` | Partial (roles Phase 03) |
| 02 | Middleware SetLocale, TrackRequestContext, EnsurePlatformUser | `app/Http/Middleware/*` | `LocaleTest`, `SecurityBoundaryTest`, `PlatformAccessTest` | Done |
| 02 | ResolveTenant, EnsureTenantActive/Membership, EnsureBranchAccess, EnsureSubscriptionActive, EnsureFeatureEnabled, EnsurePermission, ResolveCustomerSession | — | — | Pending (02–09) |
| 03 | Platform settings (contact details) | `platform_settings`, `PlatformSettingsService`, `/platform/settings`, `mezaplus:platform:contact` | `ContactSettingsTest`, `PlatformSettingsServiceTest`, `CommandsTest` | Done (other platform ops pending) |
| 03 | Onboarding, tenant admin, plans, employees, menus, engagement | — | — | Pending |
| 07.1 | `platform_settings` | migration 000100 | `SchemaAndSeedingTest` | Done |
| 07.2 | `users` | migration 000000 | `SchemaAndSeedingTest` | Done |
| 07.8 | jobs / failed_jobs / sessions | Laravel migrations | `SchemaAndSeedingTest` | Done |
| 07 | Conventions (InnoDB, utf8mb4, BIGINT, ULID, short indexes, UTC) | all migrations, `config/database.php` | `SchemaAndSeedingTest` | Done |
| 08 | Permission code convention `module.action` | gates, `config/navigation.php` | `PlatformAccessTest` | Partial (catalogue Phase 03) |
| 09.1 | Platform routes prefix `/platform`, names `platform.*` | `routes/platform.php` (dashboard, settings) | `SecurityBoundaryTest` | Partial |
| 09.2 | Tenant routes `/app/{tenant}` | `routes/tenant.php` (empty by design) | `SecurityBoundaryTest` | Pending |
| 09.3 | Public routes `/q`, `/r/{tenant}` | `routes/customer.php` (empty by design) | `SecurityBoundaryTest` | Pending |
| 09.4 | Directory structure | `app/*`, `config/*`, `lang/*`, `resources/views/{layouts,…}`, `routes/*`, `tests/*` | — | Done (structure) |
| 10 | Typed services/DTOs, events after commit, thin controllers/Livewire | `AuthenticationService`, `ProfileService`, `PlatformSettingsService`, `ContactInquiryService`, DTOs, `ContactInquirySubmitted` | `InquiryFormTest`, `PlatformSettingsServiceTest` | Done (pattern) |
| 10.3 | Livewire components | Account (3), Platform `ContactSettings`, Marketing `InquiryForm` | `ProfileTest`, `ContactSettingsTest`, `InquiryFormTest` | Partial (domain components later) |
| 11 | Marketing website (home, features, pricing, registration, demo, FAQ, contact) | `marketing/*` views | `MarketingPagesTest`, `InquiryFormTest` | Done except registration (Phase 02) |
| 11 | Platform / tenant / customer layouts | `layouts/*` | `PlatformAccessTest`, `ProfileTest`, `ErrorPagesTest` (customer area) | Done (shells) |
| 11 | UI standards: Tabler/Bootstrap 5, validation, empty states, light/dark, dynamic nav | layouts, `NavigationBuilder`, theme switcher | `ThemeTest`, screenshots | Done (foundation) |
| 11.3 | Proposed plans | `config/marketing.php`, `/pricing` labelled indicative | `MarketingPagesTest` | Done (display only; billing Phase 04) |
| 12 | Authentication: throttling, secure sessions | `AuthenticationService`, rate limiters, session config | `LoginTest`, `PasswordResetTest`, `EmailVerificationTest`, `ProfileTest` | Done |
| 12 | Web security: HTTPS, CSRF, escaped output, parameterised queries | Laravel CSRF, Blade escaping, Eloquent, `SecurityHeaders`, HSTS option | `SecurityBoundaryTest`, `ErrorPagesTest` | Done (CSP pending) |
| 12 | Privacy/data minimisation | inquiries store no IP; no national IDs | `InquiryFormTest` | Partial |
| 12 | Reliability (backups, monitoring) | request IDs in logs | — | Pending (Phase 12) |
| 13 | Runtime PHP 8.3/8.4, MySQL/MariaDB InnoDB, DB cache/session/queue | `.env.example`, `config/*` (Laravel 13, ADR-0001) | CI matrix | Done |
| 13 | Environment & custom config | `.env.example`, `config/restaurant.php` | `DisplayTimeTest` | Done |
| 13 | Deployment commands, ProductionSeeder | `docs/deployment.md`, `ProductionSeeder` | `SchemaAndSeedingTest`, CI fresh install | Done |
| 13 | Scheduled jobs | — | — | Pending (feature phases) |
| 14 | Acceptance: both languages, mobile rendering, migrations on target engine | tests + CI + screenshots | as above | Partial (hosting verification at deployment) |
| 16 | Phase-by-phase delivery, documentation, no placeholders for critical operations | `docs/*` | — | Done for Phase 01 |
