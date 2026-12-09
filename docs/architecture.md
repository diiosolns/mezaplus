# Architecture

SRS references: §02 (architecture and tenant isolation), §09.4 (directories), §10 (services/events/Livewire).

## Style

A **modular monolith** on one shared MySQL/MariaDB database, deployable to cPanel without Redis or a
persistent Node process. Tenancy (Phase 02) uses a shared database with a mandatory `tenant_id` and
path-based URLs (`/app/{tenant}`, `/r/{tenant}`).

```
Browser ─► routes (web, auth, platform, tenant*, customer*) ─► middleware ─► thin controllers / Livewire
                                                                            │
                                                     Form requests / validation, Gates & Policies
                                                                            │
                                                     Services (typed DTOs, transactions, domain exceptions)
                                                                            │
                                                     Eloquent models ─► MySQL InnoDB   Events (after commit) ─► queued listeners
* customer routes empty until Phase 07
```

## Layer conventions (binding for all phases)

| Layer | Location | Rule |
|---|---|---|
| Controllers | `app/Http/Controllers/{Marketing,Auth,Account,Onboarding,Platform,Preferences,Tenant}` (later `Customer`, `Api/V1`) | Validate (FormRequest or `validate`), authorize, call one service, return a response. No business logic. |
| Livewire | `app/Livewire/{Marketing,Account,Platform,Tenant}` (later `Customer`), views in `resources/views/livewire` | Class-based components. **Authorize in `mount()` and in every action.** Delegate to services. `#[Locked]` for properties that must not be changed by the client. |
| Services | `app/Services/{Access,Audit,Platform,Tenancy}` (later `Billing`, `Menu`, `QRCode`, …) | Public typed methods, explicit return types, own the DB transaction boundary. |
| DTOs | `app/DTOs/{Access,Platform,Tenancy}` | `final readonly` classes; created from validated input only. |
| Domain exceptions | `app/Exceptions/Domain`, `app/Exceptions/Tenancy` | Thrown by services; translated to HTTP/validation responses by callers. |
| Events | `app/Events/<Module>` | Implement `ShouldDispatchAfterCommit` when fired inside a transaction. |
| Listeners | `app/Listeners/<Module>` | Auto-discovered. Side effects (mail, notifications) are `ShouldQueue` (database queue). |
| Authorization | One `Gate::before` routes catalogue codes to `PlatformAccessService` / `TenantAccessService` (docs/permissions.md); Policies in `app/Policies` from Phase 03 | Ability names use `module.action` (SRS §08), e.g. `platform.settings.manage`. |
| Support | `app/Support` | Small framework-agnostic helpers: `Money`, `DisplayTime`, `Locales`, `ThemeResolver`, `ErrorContext`, `TenantContext`, `Access\PermissionCatalog`, `Tenancy\{TenantSlug,TenantCache}`, `Navigation\NavigationBuilder`. |
| Config | `config/mezaplus.php`, `config/restaurant.php`, `config/marketing.php`, `config/navigation.php` | Read config, never `env()`, outside config files. |

## Request pipeline

Global: `TrackRequestContext` (request id → logs, queued jobs, `X-Request-Id`; **clears `TenantContext`**) → … →
`SecurityHeaders`. Web group adds: sessions, CSRF (`PreventRequestForgery` in Laravel 13), `SetLocale`.
Route middleware aliases: `active` (`EnsureUserIsActive`), `platform` (`EnsurePlatformUser`, platform roles —
ADR-0010), `tenant.resolve`, `tenant.membership`, `tenant.active[:setup]`, `tenant.permission:<code>[,…]`
(`EnsurePermission`), `tenant.branch[:param]` (`EnsureBranchAccess`).
Unmatched URLs go through `Route::fallback` so 404 pages have session, locale and theme.

Tenant workspace (`/app/{tenant}`), in this order:

```
auth → verified → active → tenant.resolve → tenant.membership → tenant.active[:setup] → tenant.permission:<code> → SubstituteBindings → tenant.branch
```

- `ResolveTenant` looks the slug up (unscoped), sets `TenantContext` and is placed **before** `SubstituteBindings`
  in the priority list, so every route-model binding of a tenant-owned model is already scoped.
- `EnsureTenantMembership` requires an active membership of the signed-in user (404 otherwise — the restaurant's
  existence and status are not revealed). Platform roles grant nothing here (no privilege inheritance).
- `EnsureTenantActive` allows `active`; with `:setup` also lets **owners** into a `pending` restaurant. Suspended and
  archived restaurants get the 403 `tenant.unavailable` page.
- The SRS lists `ResolveTenant → EnsureTenantActive → EnsureTenantMembership`; membership is checked before status so
  non-members cannot probe status (ADR-0011).
- These three are also Livewire persistent middleware, so `/livewire/update` re-applies them.

- `EnsurePermission` (Phase 03): the member must hold at least one of the listed tenant codes (403 otherwise).
- `EnsureBranchAccess` (Phase 03) runs **after** `SubstituteBindings` (priority list): the bound `{branch}` (or the
  named parameter) must be in the member's branch scope (403 otherwise). Both are Livewire persistent middleware.
- Controllers then authorize the **record** with a policy (authority over the target, ADR-0013).

Still to come: `EnsureSubscriptionActive`, `EnsureFeatureEnabled` (Phase 04), `ResolveCustomerSession` (Phases 07/09).

## Tenancy (Phase 02, ADR-0011)

- `TenantContext` (scoped singleton) holds the current tenant and membership. It is set only by `ResolveTenant`,
  `TenantContext::run()` and the job middleware, and is cleared at the start of each request and around every
  queued job (long-lived workers never leak a tenant).
- Tenant-owned models use `BelongsToTenant`: a global `TenantScope` that **matches nothing without a context**
  (fail closed), fills `tenant_id` on create, refuses a create/update for another tenant (`TenantMismatch`) or
  without context (`MissingTenantContext`), and makes `tenant_id` immutable. Cross-tenant reads must be explicit:
  `Model::acrossTenants()` (platform screens, the onboarding service).
- Database guards: composite FK `membership_roles (tenant_id, membership_id) → tenant_memberships (tenant_id, id)`,
  `(tenant_id, id)` unique keys on branches/menus/memberships for Phase 03+ composite FKs, one primary branch per tenant.
- Livewire: components use `App\Livewire\Concerns\TenantAware` — a `#[Locked]` tenant public id captured on mount
  and re-checked on every hydrate (tenant, active membership, status) plus persistent middleware.
- Jobs: `App\Jobs\Concerns\TenantAware` captures the tenant id at dispatch; the `WithTenantContext` job middleware
  runs the job inside `TenantContext::run()` and deletes it if the tenant no longer exists.
- Cache: `TenantCache::key($tenantId, …)` → `tenant:{id}:…`. Exports (Phase 11) take an explicit tenant id.
- Onboarding: `TenantRegistrationService` creates tenant, settings, owner membership, primary branch and draft menu in
  **one transaction**; `TenantRegistered` is dispatched after commit (ADR-0012). Status changes go through
  `TenantStatusService` under `lockForUpdate`.
- Audit: `AuditService` writes append-only `activity_logs` rows (actor, tenant, subject, request id, IP).

## Access: employees, roles, branches (Phase 03, ADR-0013)

- `TenantAccessService::can($user, $code, ?$tenant, ?$branch)` answers every tenant permission check (`Gate::before`);
  passing a branch also requires `canAccessBranch()`. `branchIds($membership)` returns `null` for all branches.
- `AccessAuthority` holds the no-escalation rules: assignable roles/permissions ⊆ the actor's, branches within the
  actor's scope, manageable targets ⊆ the actor (never the owner or oneself). Policies (`TenantMembershipPolicy`,
  `RolePolicy`, `BranchPolicy`, `EmployeeInvitationPolicy`, `UserPolicy`) and services both call it.
- `EmployeeService` (invite, resend, revoke, accept, registerAndAccept, add, updateAccess/Details, deactivate,
  reactivate, transferOwnership), `RoleService`, `BranchService`, `PlatformUserService`: one transaction each,
  `lockForUpdate` on the rows they decide on (invitation row for acceptance, tenant row for ownership and primary
  branch), audit record, events (`EmployeeInvited`, `EmployeeAccessChanged`, after commit) and mail after commit.
- Invitations are accepted outside the workspace (`/invitations/{token}`), so `EmployeeService::accept()` sets the
  tenant context itself from the invitation.
- Livewire tables (`EmployeeTable`, `InvitationTable`, `Platform\UserTable`) re-authorize each action against the
  record; a stale component of a demoted or deactivated member gets 403.
- Navigation (`config/navigation.php`) shows Employees/Roles/Branches and platform Users only to holders of the
  matching permission; the routes enforce the same codes.

## Billing: plans, subscriptions, features (Phase 04, ADR-0014)

- Catalogue: `subscription_plans` → `subscription_plan_prices` (per billing cycle, `DECIMAL(18,2)`) and `plan_features` → `features`
  (`config/features.php`; boolean features and `*.limit` features where `usage_limit` null = unlimited). Seeded
  idempotently by `BillingCatalogSeeder`; edited by the platform in the Livewire `SubscriptionPlanBuilder` through
  `PlanCatalogService` (a plan with subscribers keeps its code; prices apply to new invoices only).
- One `tenant_subscriptions` row per restaurant. `SubscriptionService` owns the lifecycle (trial → active → grace →
  restricted; cancel at period end, resume, renew, plan change, platform change/extend). The **effective status is
  computed from the dates** (`effectiveStatus()`), so access is correct even before the hourly
  `ProcessSubscriptionsJob` writes it (`sync()`, which dispatches `SubscriptionExpired`).
- Plan changes: upgrades invoice the pro-rated difference (unused credit from the last paid invoice; trials earn
  none) and switch when paid; downgrades are scheduled for the period end; usage over a lower limit is never deleted.
- `InvoiceService` numbers invoices per year under a lock; `PaymentService` is **manual only**: restaurant payment
  notices (pending) and platform-recorded/confirmed payments; an invoice at zero balance is paid and
  `applyPaidInvoice()` restores or extends access in the same transaction. References are unique per method among
  non-rejected payments; forms carry an idempotency key. **Lock order: subscription row, then invoice row.**
- `FeatureAccessService` (scoped per request) answers `enabled()` / `limit()` / `usage()` and `reserve()`, the single
  quota gate: inside the caller's transaction it locks the `tenants` row, refuses a restricted subscription
  (`SubscriptionRestricted`) or an exceeded limit (`QuotaExceeded`). Branches and employees (active non-owner
  members + open invitations) are built in; later modules `registerCounter()`.
- Middleware: `subscription.active` (`EnsureSubscriptionActive`) guards the workspace; recovery routes
  (subscription, invoices, employee/branch lists and deactivation) stay reachable. `feature:<code>`
  (`EnsureFeatureEnabled`) gates plan features. Both run on Livewire update requests too.
- Jobs: `ProcessSubscriptionsJob` (hourly: sync statuses, issue renewal invoices) and `SendSubscriptionRemindersJob`
  (daily 08:00; each reminder sent once per period). Commands `mezaplus:billing:process` and
  `mezaplus:billing:backfill` (gives existing restaurants a trial).
- No payment gateway yet: Snippe is the proposed gateway, sandbox first, and live charges need separate approval.

## Restaurant setup: profile, branding, hours, tables (Phase 05, ADR-0015)

- `RestaurantProfileService` owns the one `restaurant_profiles` row (created at registration, or lazily for older
  restaurants), contacts, social links (`SocialPlatform::allows()`: https on the network's own host), the timezone
  (on `tenants`) and the logo/cover (stored through `MediaService`, the old asset deleted after the swap).
- `MediaService` is the only way files enter the system: size → real type (`finfo`) → `getimagesize` agreement →
  side/pixel limits → GD decode → EXIF orientation → fit to the purpose box → **WebP re-encode** (drops metadata and
  appended payloads) → private disk `tenants/{public_id}/media/{ulid}.webp` → DB row in a transaction (file removed if
  it fails). Files are served only by `MediaController` to members (nosniff, sandbox CSP, ETag).
- `BrandingService` validates allowlisted values (`#rrggbb`, `BrandTheme`, `BrandLayout`, `BrandFont` system stacks)
  and gates advanced fields on `branding.advanced`. `publicBranding()` returns a cached `PublicBranding` DTO
  (`TenantCache` key `branding:public:v1:{advanced|basic}`, cleared after commit) with the contrast text colour and CSS
  variables; after a downgrade, saved advanced values are kept and the DTO uses defaults. The Livewire
  `BrandingEditor` previews with `build($draft)` and saves through the service.
- `BranchHoursService`: up to 3 periods a day in the restaurant's local time; `closes <= opens` runs past midnight;
  overlap checks across the whole week (circular, so Sunday night spills into Monday); a date exception replaces the
  day and the previous night's spill. `isOpenAt()` / `periodsOn()` give answers in the tenant timezone for Phase 07.
- `TableService`: numbers unique per branch (case-insensitive collation), pre-checked for a friendly message, the
  unique index decides races (`UniqueConstraintViolationException` → `DuplicateTableNumber`); ranges of up to 100.
- `PublishReadinessService` (scoped) lists blocking and recommended items; later phases add items with `extend()`.

## Digital menu (Phase 06, ADR-0016)

- Models in `app/Models/Menu`: menus (+ translations, branches, schedules), categories (two levels, composite FK keeps
  a parent in the same menu), the restaurant-wide **item library** (items, translations, sizes, branch prices, photos),
  placements (`menu_item_categories`), modifier groups and options, dietary tags (per restaurant) and allergens
  (global). Every tenant table uses `BelongsToTenant`; links are guarded twice: the service checks the tenant and the
  composite foreign keys `(tenant_id, …)` refuse a cross-tenant row.
- Services (`app/Services/Menu`): `MenuService` (lifecycle, publish check returning `MenuPublishCheck`, row locks),
  `MenuCategoryService`, `MenuItemService` (create/duplicate/restore reserve `menu_items.limit` through
  `FeatureAccessService` under the tenant lock), `ModifierGroupService`, `DietaryTagService`,
  `MenuBranchOverrideService`, `MenuPricingService::resolve(item, branch, variant)` → `ResolvedPrice`, and
  `MenuAvailabilityService` (`resolve()`, `publicMenu()`, `isAvailable()`, `nextChange()`), which never returns drafts
  or archived menus and checks the restaurant status and subscription. `MenuViewBuilder` turns a menu into the
  display array used by the preview and, in Phase 07, the public pages.
- Schedules: `Support\Time\WeeklySchedule` (up to 3 windows a day, overnight windows, restaurant timezone).
- Caching: `MenuCache` stores the active menu ids per branch and each rendered view per menu, branch and locale under
  the tenant prefix; entries expire at the next schedule boundary (≤ 1 day). `MenuPublished`, `MenuUpdated` and
  `MenuItemUpdated` are dispatched after commit; `InvalidateMenuCache` bumps the tenant's menu cache version.
- UI: `MenuController` and friends stay thin; Livewire `MenuBuilder`, `CategorySorter`, `MenuItemForm` and
  `AvailabilityManager` call the same services and re-check policies (`MenuPolicy`, `MenuItemPolicy`) on every action.
  Reordering uses Alpine native drag-and-drop plus up/down buttons. The preview (`tenant.menus.preview`) is for
  members only and renders drafts.

## QR codes and customer portal (Phase 07, ADR-0017)

- Models in `app/Models/Qr`: `QrCode` (permanent `public_token`, hidden from serialisation; `public_id` for staff
  URLs), `QrScanEvent`, `VisitorSession`, `EngagementEvent`, all `BelongsToTenant`. Enums in `app/Enums/Qr`.
- Services (`app/Services/Qr`): `QRCodeService` (generate, bulk table codes, update name/design, deactivate,
  activate, `resolve(token)` across restaurants; reserves `qr_codes.limit` under the tenant row lock; destination
  checks backed by composite keys and a CHECK constraint), `QrDesign` (validated design settings), `QrMatrixEncoder`
  (chillerlan/php-qrcode, ECC Q or H with logo space), `QRCodeExportService` (PNG with GD, SVG, PDF through
  `Support\Pdf\PdfDocument`), `PublicPortal` (restaurant by slug, branch, language, plan visibility) and
  `ScanTrackingService` (visitor HMAC, scans, visits, views; never throws).
- Scan flow (`Customer\QrScanController`, SRS §04): token → code → restaurant (sets `TenantContext` with source
  `qr_token`) → checks (identical 404 / 503) → record scan → branch → `MenuAvailabilityService::resolve()` → redirect
  to the only menu or the menu list. The redirect is built from route names, never from stored URLs.
- Portal (`Customer\PortalController`): renders `MenuAvailabilityService::publicMenu()` output (cached per restaurant,
  branch and locale since Phase 06) with `layouts/portal.blade.php`; no session, CSRF or Livewire (`portal` middleware
  group); search and category chips in `resources/js/portal.js`. Services are resolved per request, not in the
  constructor, because the router keeps controller instances and they depend on the request-scoped `TenantContext`.
- Events: `QRCodeScanned` (after commit) → `RecordScanEngagement` writes the `qr_scan` engagement event.
  `CleanupExpiredVisitorSessionsJob` runs daily.
- Staff UI: `Tenant\Qr\QrCodeController` (index, downloads, branch sheet, status, bulk tables) and Livewire
  `QRCodeGenerator`; `QrCodePolicy` adds branch scope to the `qr_codes.*` permissions.

## Campaigns and coupons (Phase 08, ADR-0018)

- Models in `app/Models/Campaign` (`Campaign` with `reward`, `rules`, `limits`, `schedules`, `branches`, `menuItems`,
  `categories`, `banner`, `coupons`; `Coupon` hides its hash, ciphertext and token hash; `CouponRedemption` hides the
  idempotency key), all `BelongsToTenant`. Enums in `app/Enums/Campaign`; exceptions `CampaignRuleViolation` and
  `CouponRejected(reason, message, field)`; DTOs in `app/DTOs/Campaign`.
- Services (`app/Services/Campaign`):
  - `CampaignInput` validates builder input (allowlisted types, public ids looked up inside the restaurant, dates in
    the restaurant timezone stored in UTC) and `CampaignService` runs the lifecycle (create, update with locked
    settings once vouchers exist, publish reserving `campaigns.limit`, pause, resume, end, archive, banner,
    `processSchedules`), audited as `campaign.*`.
  - `CampaignEligibilityService::evaluate()` (features, type, audience, running, branch, day/time window, quota) and
    `CampaignSelectionService::availableOffers()` (running offers cached 60 s per restaurant, cleared after commit by
    `RefreshCampaignCache`).
  - `CouponIssuanceService::claim()` locks campaign → limits, checks eligibility, counts the claim and creates the
    voucher (`VoucherCode`: Crockford code, HMAC hash, encrypted copy, link token). `ClaimToken` signs and spends the
    claim form token.
  - `CouponRedemptionService::validate()` (read-only) and `redeem()` (idempotency replay, transaction with 3 attempts,
    locks campaign → limits → coupon, rules, `DiscountCalculator`, one non-stackable voucher per receipt,
    `coupon.redeemed` audit), `reverse()` (7 days, voids the voucher).
- Events (after commit): `CampaignPublished` (any change of a published campaign), `CouponClaimed`, `CouponRedeemed`;
  listeners `RefreshCampaignCache` and `RecordCouponEngagement` (never throws). Jobs: `ProcessCampaignSchedulesJob`
  (every minute), `ExpireCouponsJob` (every 5 minutes).
- Customer side: `Customer\OfferController` (extends `PortalController`): offers list and page, the claim POST (the
  only POST on the session-less portal: signed token + nonce cookie + Origin check + `throttle:offer-claim`), the
  holder's private voucher page and "My vouchers". `QrScanController` sends offer QR codes to the offer while it runs.
- Staff side: `Tenant\Campaign\CampaignController` and Livewire `CampaignBuilder` (`CampaignPolicy`: permission +
  all-branch scope); `Tenant\Campaign\CouponController` (Vouchers screen, JSON `validate` and `redeem`, `reverse`)
  and Livewire `CouponValidator`.

## Customers, verification and visits (Phase 09, ADR-0019)

- Models in `app/Models/Customer` (`Customer` with encrypted `phone()`/`email()`, `maskedPhone()`/`maskedEmail()`,
  hidden hashes; `CustomerConsent`, `CustomerVisit`, `CustomerVerificationChallenge`, `CustomerSession`), all
  `BelongsToTenant`; `Notification\NotificationLog` (not tenant-scoped, platform mail may have no restaurant). Enums
  in `app/Enums/Customer` and `app/Enums/Notification`; exception `CustomerRejected(reason, message, field)`; DTOs
  `IssuedChallenge`, `VerifiedCustomer`, `VisitResult`.
- Identity helpers: `Support\Customer\ContactIdentity` (E.164 phone, lower-case email, HMAC blind index per
  restaurant), `ContactMask`, `Support\Receipt` (receipt normalisation shared with redemptions).
- Services (`app/Services/Customer`):
  - `CustomerVerificationService::request()` (channel check, throttles per address, one open challenge per address,
    code HMAC, browser binding, generic answer; blocked customers get nothing) and `confirm()` (locks the challenge,
    counts wrong tries, finds or creates the customer, records consents, audits `customer.registered`/`verified`).
  - `CustomerSessionService` (start with rotation, resolve per restaurant with idle and absolute expiry, end, endAll).
  - `CustomerService` (profile, staff update, block, consent grant/withdraw, visitor linking, visit codes, search by
    blind index or name prefix), `CustomerPrivacyService` (export, erase in place, retention),
    `CustomerVisitService` (record with receipt and idempotency, record for a redemption, reverse, count).
  - `PortalFormToken` signs and spends account form tokens (purpose + restaurant + nonce cookie).
- Notifications: `Contracts\Notifications\SmsGateway` bound from `CUSTOMER_SMS_DRIVER` (only `DisabledSmsGateway`),
  `Services\Notification\VerificationCodeSender` (email via `Notification::route('mail')->notifyNow()` only with a
  real mailer, or SMS; writes `notification_logs`; never logs the code or address), `VerificationCodeNotification`.
- Middleware `customer.session` (`ResolveCustomerSession`) on every portal route puts the signed-in customer on the
  request. `Customer\AccountController` (extends `PortalController`): sign-in, code confirmation, *My account*,
  profile, consent, export, delete, sign-out; every POST needs a form token, the nonce cookie and a same-site Origin.
- Campaign integration: `CampaignEligibilityService::identity()` (verified audience, consent, welcome, returning,
  birthday) and the per-customer limit; `CampaignSelectionService` filters personal offers for the customer;
  `CouponIssuanceService::claim()` locks campaign → limits → customer and stores `customer_id`;
  `CouponRedemptionService` records the visit through `CustomerVisitService::recordForRedemption()`.
- Staff side: `Tenant\Customer\CustomerController` (`CustomerPolicy`: view, viewContact, update, export) with
  Livewire `CustomerTable`; `Tenant\Customer\VisitController` with Livewire `VisitRecorder`.
- Event `CustomerVisitRecorded` (after commit). Jobs: `CleanupExpiredVerificationCodesJob` (hourly),
  `EraseInactiveCustomersJob` (daily 03:40, per restaurant).

## Loyalty points, stamps and rewards (Phase 10, ADR-0020)

- Models in `app/Models/Loyalty` (`LoyaltyProgram`, `LoyaltyAccount`, `LoyaltyTransaction`, `LoyaltyPointLot`,
  `LoyaltyPointAllocation`, `LoyaltyReward`, `LoyaltyRewardClaim`, `LoyaltyRewardRedemption`), all `BelongsToTenant`.
  `LoyaltyTransaction` and `LoyaltyPointAllocation` throw on update and delete. Enums in `app/Enums/Loyalty`
  (`ProgramType` points/visits, `UnitType` points/stamps, `ProgramStatus`, `TransactionType`, `RewardType`,
  `RewardStatus`, `ClaimStatus`, `AccountStatus`); exception `LoyaltyRejected(reason, message, field)`; DTOs
  `EarningResult`, `ClaimResult`; `config/loyalty.php`.
- Services (`app/Services/Loyalty`):
  - `LoyaltyLedgerService` — the only writer of balances and lots: `credit()` (transaction + lot), `debit()`
    (expire due lots first, then allocate earliest-expiry-first with row locks; refuses below zero), `refund()` (back
    to the original lots, a new lot for an expired share), `expireLot()`/`expireDue()`, `forfeit()`, `available()`,
    `reconcile()`. Every write goes through an idempotency key unique per restaurant.
  - `LoyaltyEarningService` — `earnForVisit()` (called by `CustomerVisitService` in the visit's transaction: rules,
    rounding in integer cents, welcome/birthday bonuses, auto-join), `reverseForVisit()`, `award()` (the award form:
    records the visit with `loyalty.award`), `adjust()`, `enrol()`/`join()`.
  - `LoyaltyProgramService` — save with plan and branch checks, lifecycle, rewards and reward images.
  - `LoyaltyRewardService` — `claim()` (lock customer → reward → account → lots; stock, per-customer limit, deduct,
    issue code), `find()`/`redeem()` (claim row locked, once per voucher), `void()`, `reverseRedemption()`,
    `expire()`, `voidForClosedAccount()`, `redeemable()` for restricted plans.
  - `LoyaltyExpiryService` (`expireLots()`, `expireClaims()`; a busy account is skipped and retried next run),
    `LoyaltyInput` (form parsing), `RewardCode` (10-character Crockford code, HMAC, last 4, encrypted copy).
- Integration: `CustomerVisitService` earns and reverses inside the visit transaction; `CustomerPrivacyService`
  exports loyalty data and, on erasure, voids open claims and forfeits units; `QRCodeService` and `QrScanController`
  handle `loyalty` codes; `CampaignEligibilityService` treats `loyalty` offers as members-only personal offers;
  `VisitRecorder` shows what a visit earned.
- HTTP: `Tenant\Loyalty\LoyaltyController` (programme, rewards, member page, adjust, void) and
  `LoyaltyCounterController` (award, redeem, reverse; JSON with reason → status mapping); `LoyaltyProgramPolicy`;
  Livewire `LoyaltyProgramBuilder`, `PointsAwardForm`, `RewardRedeemer`. Portal `Customer\LoyaltyController` with
  the shared `Customer\Concerns\PortalForms` trait (form token, Origin check, nonce cookie) also used by
  `AccountController`. Rate limiters `loyalty-member` (10/min per IP) and `loyalty-staff` (30/min per user).
- Events (all `ShouldDispatchAfterCommit`): `LoyaltyPointsEarned`, `LoyaltyRewardClaimed`, `LoyaltyRewardRedeemed`;
  listener `RecordLoyaltyEngagement` writes engagement events. Jobs: `ExpireLoyaltyPointsJob` (hourly),
  `ExpireRewardClaimsJob` (every 5 minutes), `ReconcileLoyaltyJob` (daily 04:10); command `loyalty:reconcile`.
- Lock order everywhere: customer → reward → account → claim → lots by id (ADR-0020 "Lock order").

## Analytics, feedback and platform operations (Phase 11, ADR-0021)

- Analytics (`app/Services/Analytics`, `app/Support/Analytics/MetricCatalog`):
  - `AnalyticsService::aggregateDaily(tenant, date)` converts the restaurant's local day to a UTC range, collects
    every metric from the source tables with explicit `tenant_id` (jobs run without a request) and, under
    `Cache::lock("analytics:{tenant}:{date}")`, deletes and re-inserts the day in one transaction. `recentDates()`
    and `datesChangedSince()` (reversals, hidden feedback, erased comments) pick the days to recompute.
  - `ReportService` resolves filters (dates, plan limit, branch scope, offer) into a `ReportFilters` DTO and reads
    `analytics_daily` (branch rows for branch-limited staff, `branch_key` 0 for the whole restaurant); unique
    visitors and repeat customers are counted live from the source tables up to 90 days. `ReportSummary` builds the
    tiles, `ReportTables` the tables (daily, offers, items, QR codes, branches, staff, loyalty, subscription).
  - `ExportService` authorises (feature, permission, `subscription.view` for the subscription report), writes small
    exports at once and queues large ones (`GenerateReportExportJob`, `TenantAware`, rechecks access) into
    `exports/{tenant}/{public_id}`; `download()` is for the requester only; `cleanup()` deletes expired files.
    Writers in `app/Support/Export`: `CsvWriter` (formula protection), `XlsxWriter` (ZipArchive), `PdfTableWriter`
    (on `PdfDocument`).
  - Jobs: `AggregateAnalyticsJob` (hourly :07), `GenerateDailyAnalyticsJob` (02:20), `CleanupReportExportsJob`
    (hourly :37); command `analytics:rebuild`. Livewire `Tenant\Analytics\DashboardMetrics` and
    `AnalyticsDashboard`; `Tenant\Analytics\ReportController` for exports and downloads.
- Feedback (`app/Services/Feedback`): `FeedbackService` (submit with HMAC dedupe key, visibility by branch scope,
  read/respond/hide/restore/archive, retention, staff notifications), `ReviewLinkService` (https URL check, max 10).
  Portal `Customer\FeedbackController` (form, thank-you page; `PortalForms` token + Origin check); staff
  `Tenant\Feedback\FeedbackController` and `ReviewLinkController`. Job `ApplyFeedbackRetentionJob` (04:30).
- Platform (`app/Services/Platform`): `PlatformMetricsService`, `AnnouncementService`, `SupportTicketService`
  (`recordAccess()` audits support access in the restaurant), `JobHealthService` (backlog, failed jobs,
  retry/forget via `queue:retry`/`queue:forget`), `ScheduledTaskMonitor` (heartbeat: the scheduler's `before` hook
  and the queue's `JobProcessing`/`JobProcessed`/`JobFailed` events, configured in `config/operations.php`).
  Controllers `Platform\OperationsController`, `AnnouncementController`, `SupportController`,
  `NotificationTemplateController`; restaurant side `Tenant\Support\SupportTicketController`,
  `Tenant\AuditLogController` (both audit screens use `AuditLogQuery` and the shared `audit/index` view).
- Notifications: `NotificationEvents` (four events with built-in EN text and placeholders),
  `NotificationTemplateService` (saved templates with fallback, cached), `SendOperationalNotificationJob`
  (after commit; recipient a user who can sign in, or a customer with a verified address who is not erased; logged
  in `notification_logs` with a masked address), `OperationalMail`.

## Security hardening and operations (Phase 12, ADR-0022)

- **Two-step sign-in:** `Support\Security\Totp` (RFC 6238, no package) and `Services\Access\TwoFactorService`
  (enrol, challenge under a row lock with replay protection, recovery codes as keyed hashes, disable, audited reset;
  `mezaplus:two-factor:reset` as last resort). `AuthenticationService` is split into `verifyCredentials()` (throttled)
  and `login()`; `LoginController` parks a pending sign-in in the regenerated session and
  `TwoFactorChallengeController` completes it. `EnsureTwoFactorEnrolled` (`two-factor`) guards the platform routes and
  is a Livewire persistent middleware next to `EnsurePlatformUser`.
- **Backups:** `Services\Operations\BackupService` (mysqldump or a PHP export in one snapshot, media archive,
  manifest with checksums, retention, `restoreInto()` for the restore check); `DatabaseBackupJob` (scheduler process,
  daily) and `VerifyBackupJob` (weekly, only with a verify database); commands `backup:run|list|verify`.
- **Logs:** `Support\Logging\RedactSensitiveData` is a tap on the `single` and `daily` channels; `LogSummaryService`
  reads the newest log file for the health page.
- **Headers:** `SecurityHeaders` adds the CSP with Vite's per-request nonce (Livewire reuses it) by area: portal
  without `'unsafe-eval'`, staff enforced or report-only by config, marketing enforced; `/csp-report` logs reports.
  Confirmations and auto-submit use `data-confirm` / `data-autosubmit` (`resources/js/forms.js`) instead of inline
  handlers. Trusted proxies come from config (`AppServiceProvider`).
- **Queue on cPanel:** the scheduler starts a short-lived `queue:work --stop-when-empty` every minute with
  `withoutOverlapping`, so one cron entry runs everything.

## Front end

- `resources/js/app.js` imports Tabler's bundled Bootstrap JS and registers the Alpine `themeSwitcher` component on
  `alpine:init`. **Alpine is provided by Livewire's `@livewireScripts`** and must never be imported or started
  separately (prevents double initialisation; verified in-browser: `window.Alpine` present, one Livewire script).
- Theme: server renders `data-bs-theme` from user preference → cookie → `auto`; a tiny inline script resolves
  `auto` with `prefers-color-scheme` before CSS paints (no flash).
- Layouts live in `resources/views/layouts/{marketing,platform,tenant,customer}.blade.php`; error pages use a
  standalone `errors/layout.blade.php` that needs no database or session.

## Time, money, language

- Storage: UTC (`app.timezone = UTC`; MySQL session `time_zone = +00:00`). Display: `DisplayTime` converts to
  `mezaplus.display_timezone` (Africa/Dar_es_Salaam).
- Money: `DECIMAL(18,2)` stored, handled as strings, formatted by `Money::format()` (no floats). Default currency TZS.
- Language: English and Swahili; JSON strings in `lang/sw.json`, groups in `lang/{en,sw}/*.php`. A unit test fails if
  any `__('…')` string lacks a Swahili translation.

## Caching

Public portal pages are sent with `Cache-Control: private, no-cache` and `Vary: Cookie` (no shared caching of
tenant pages); `/q/{token}` responses with `no-store`; public images with `public, max-age=604800`. Offer pages,
the claim and the voucher pages are `no-store` (voucher pages also `Referrer-Policy: no-referrer` and `noindex`).

`CampaignSelectionService` caches the ids of running offers per restaurant for 60 s (`campaigns:running:{tenant}`);
every campaign change clears it after commit, and eligibility is always evaluated live.

`BrandingService::publicBranding()` caches the public branding per tenant and advanced flag; every profile, social,
image and branding change clears it after commit.

`PlatformSettingsService` caches the platform settings map under `platform:settings:v1` and invalidates **after
commit**. Every tenant cache key includes the tenant id (`TenantCache`, `tenant:{id}:…`); permission codes are memoised
per request in `TenantContext`, not in the shared cache.
