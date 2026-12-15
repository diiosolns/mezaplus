# Changelog

All notable changes are recorded here. Versions follow the phase delivery plan (SRS §15).

## Forms on wide screens — merged 2026-12-15

### Fixed
- Sign-in, register, password, two-factor and invitation pages no longer stretch across laptop screens. The marketing
  layout had `layout-fluid`, which made every container full width; it is removed, so `container-tight` (32rem),
  `container-narrow` and `container-xl` apply again. Phones are unchanged.
- Dashboard forms that were not in a grid column are capped: new menu item (same 8-column width as editing),
  modifier group and e-mail templates (64rem), announcements (48rem). New `.mp-form` / `.mp-form-wide` CSS helpers.

## Security updates — merged 2026-12-15 (`91e6473`)

### Security
- `laravel/framework` v13.45.0 → v13.46.0 (six medium advisories, including an open redirect in
  `RedirectResponse::enforceSameOrigin()`), `guzzlehttp/guzzle` 8.6.2 → 8.7.0 (one low advisory), plus the patch
  releases they pull in (Symfony 7.4.26, league/commonmark, laravel/prompts). `composer audit` is clean again.

## Built assets in the repository — ready for review (not merged)

### Changed
- `public/build` (Vite output: CSS, JavaScript, icon fonts, manifest; about 2 MB) is committed, so installing,
  testing or deploying MezaPlus no longer needs Node.js. The CI frontend job rebuilds and fails if the committed files
  differ from `resources/css` and `resources/js`. Node is only needed to change those sources.

## After Phase 12: static analysis — merged 2026-12-09 (`b2dde55`)

### Added
- Larastan 3 at level 5 (`phpstan.neon`) in the CI lint job (approved decision 1, ADR-0022 §9); 0 errors.

### Fixed
- Unreachable `=== false` checks after `CarbonImmutable::createFromFormat` now test `null` (5 places; inputs were
  already validated, so behaviour is unchanged).
- Doc types corrected so the analysis can trust them: the tenant opt-out scope, branch lists in five Livewire
  components, feedback relations, export rows and menu inputs (optional names, any keys), report breakdown keys.
- Small clean-ups: redundant `?->` before `??`, dead null checks, an unused property, explicit `default` arms in two
  `match` expressions, an audit-log page that called `pluck()` through the paginator contract.

### Changed
- Docs: the two proposed traceability exceptions are approved (privacy compliance not certified; real phones at
  the pilot); blocker B11 resolved; Phase 12 recorded as merged.

## Phase 12: QA, deployment and pilot readiness — merged 2026-12-09 (`766772c`)

### Added
- Two-step sign-in (ADR-0022 §1): TOTP with an authenticator app, 10 single-use recovery codes, replay protection
  under a row lock, a 5-minute pending sign-in with 5 attempts and `throttle:two-factor`. Optional for restaurant staff
  (**Account → Security**), required for every platform user (`two-factor` middleware on the platform routes and
  Livewire). Audited reset on the platform user page (`platform.users.manage`; owners only for owners) and
  `php artisan mezaplus:two-factor:reset` as a last resort. Migration `2026_12_16_100100_add_two_factor_to_users`
  (4 nullable columns).
- Backups (ADR-0022 §2): `BackupService`, `DatabaseBackupJob` daily at 01:40 (mysqldump or a PHP export in one
  snapshot, restaurant images, manifest with checksums, private files, 14 days / newest 3), `VerifyBackupJob` weekly
  into a separate database; `backup:run`, `backup:list`, `backup:verify`; backups card on **/platform/health**.
- Logs (ADR-0022 §3): redaction of e-mails, phones, tokens and secrets on the `single`/`daily` channels, 14-day daily
  logs (`LOG_DAILY_DAYS`), errors of the last 24 hours on the health page.
- Browser security (ADR-0022 §4): nonce-based Content-Security-Policy on every page (portal without eval; staff
  enforced by default after a clean browser pass, `MEZAPLUS_CSP_STAFF_MODE=report` to relax), `POST /csp-report`,
  `TRUSTED_PROXIES`, `data-confirm`/`data-autosubmit` instead of 22 inline handlers; compression and year-long caching
  of hashed assets in `public/.htaccess`.
- Operations: the scheduler starts the queue worker without overlap (`QUEUE_WORKER_FROM_SCHEDULER`), so one cron
  entry is enough.
- Documentation: cPanel runbook (docs/deployment.md), docs/operations (backups, monitoring, retention, incident
  response), EN/SW quick guides (Swahili pending native review), docs/pilot (readiness report, blockers, checklist,
  training, acceptance sign-off, release notes), ADR-0022 (incl. SRS job-name differences).
- Tests: `TwoFactorTest`, `TwoFactorConcurrencyTest`, `HardeningTest`, `BackupTest`, `CrossTenantSweepTest`
  (30 tests); 690 tests in total.

### Changed
- The private `local` disk is no longer served by URL (`serve => false`).
- Accessibility fixes from an axe WCAG 2.1 AA pass (header menu names, report tabs and table region, contrast,
  empty customer links, underlined links in grey text).
- `.env.example` lists all Phase 12 settings; `BACKUP_KEEP_MIN` is configurable.

### Not done
- Larastan (approved decision 1) could not be installed in the development environment; added after the merge
  (see above).
- Real cPanel staging, real devices and pilot acceptance need the owner (docs/pilot/blockers.md).

## Phase 11: Analytics, feedback and platform operations — merged 2026-12-08 (`2ab348e`)

### Added
- Daily analytics (ADR-0021 §1–4): `analytics_daily` per restaurant, local day, branch and dimension, recomputed from
  the source tables in one transaction under a per-day lock (`AnalyticsService::aggregateDaily()`); hourly job for
  today and yesterday, nightly job for the last 3 days and any day corrected later; `php artisan analytics:rebuild
  {from} {to} {--tenant=}`. A metric catalogue with a definition for every figure. Scans, unique visitors, portal
  sessions, menu/category/item views, offer impressions and views, vouchers claimed/redeemed/expired, discounts
  given, new verified customers, verified visits, verified purchase value, loyalty units and rewards, feedback.
- New portal events: category taps (`category_view`, same-site beacon, `throttle:portal-beacon`) and offer
  impressions (`offer_impression`).
- Workspace dashboard **How your restaurant is doing** (Livewire `DashboardMetrics`, 7/30 days) and **Reports**
  (Livewire `AnalyticsDashboard`): period, branch and offer filters, advanced modal, chart, daily/offers/menu
  items/QR codes/loyalty tables; branch comparison and staff activity with `analytics.advanced`; subscription
  history. Starter shows the last 90 days. Branch-limited staff see only their branches.
- Exports (`reports.export` feature and permission): CSV with formula-injection protection, Excel (ZipArchive) and
  PDF (Phase 07 writer), no new packages. Up to 5,000 rows download at once; larger CSV/Excel exports are queued to
  private storage for the requester only and deleted after 24 hours (`CleanupReportExportsJob`); audited.
- Customer feedback (ADR-0021 §9–12): `/r/{slug}/feedback` with rating, comment and branch, signed form token,
  same-site check, 10 per IP per hour, one per browser or customer, branch and day; thank-you page with the
  restaurant's review links for everyone (no review gating, no reward); **Feedback QR** type; *My feedback* with
  replies on the customer's account. Staff inbox with filters, replies (`feedback.respond`), hide/restore/archive,
  review links and the new-feedback e-mail switch. Reply e-mails only with the customer's consent and a verified
  address.
- Platform operations (ADR-0021 §13–19): permissions `platform.analytics.view`, `platform.announcements.manage`,
  `platform.support.view`, `platform.support.manage`, `platform.health.view`, `platform.jobs.manage`; platform
  dashboard figures and **Analytics** (contracted monthly value and confirmed payments kept apart, no customer
  data); **Announcements** with audience and dates, dismissible workspace banner; **Support** tickets (text only,
  platform access recorded in the restaurant's audit log); **Audit log** screens for the platform and each
  restaurant (`audit_logs.view`); **Health** with scheduled-task heartbeat (`scheduled_task_runs`), queue backlog and
  failed jobs (retry/delete audited); **E-mail templates** (EN/SW) for four operational e-mails sent after commit
  and logged in `notification_logs`.
- Retention: feedback older than 24 months keeps only its rating (`ApplyFeedbackRetentionJob`, daily 04:30).
- 3 additive migrations (12 tables), `config/operations.php`, rate limiters `portal-beacon`, `feedback`, `exports`
  and `support`, ~400 Swahili strings, 41 new tests (real MySQL/MariaDB concurrency for feedback dedupe and reruns).

### Changed
- Erasing a customer empties their feedback comments (ratings stay); the data export includes feedback.
- Opening a restaurant on the platform is recorded in its audit log (`support.tenant_viewed`).
- CSV cells such as `-1,200` are treated as numbers, not formulas.
- The administrator guide named the paid plans "Business and Enterprise"; they are Business and Premium.

### Fixed
- Portal pages with forms (account sign-in, loyalty join and claim since Phases 09–10, feedback) were sent with
  `Referrer-Policy: no-referrer`, so browsers posted their forms with `Origin: null` and the same-origin check refused
  them (403). They now use `same-origin`; other sites still get no referrer. Found in the browser walkthrough; the
  HTTP tests had set the Origin header themselves.
- Filled stars (ratings) used an icon missing from the icon font; they are now plain ★ characters.

## Phase 10: Points, visit stamps and rewards — merged 2026-12-08 (`6ed61cf`)

### Added
- Loyalty programmes (ADR-0020): one live programme per restaurant, **points** (TZS spend unit × rate, minimum spend)
  or **visit stamps** (per visit, at most one stamp visit per customer, branch and day); welcome and birthday bonuses;
  optional expiry in days; programme branches; lifecycle draft → active ↔ paused → archived; Livewire
  `LoyaltyProgramBuilder` with a live preview. Needs the plan feature `loyalty.points.enabled` or
  `loyalty.visits.enabled`.
- Earning only from verified visits (Phase 09), in the same transaction as the visit: integer-cent rounding down,
  one earning per visit (idempotency keys), receipts unique per branch; customers join automatically or with *Join*.
  New **Award points** screen (Livewire `PointsAwardForm`, `loyalty.award`): find the customer by visit code or
  8-digit membership number, record receipt and amount.
- Ledger: immutable signed `loyalty_transactions`, summary balances, point lots with earliest-expiry-first allocation
  (`loyalty_point_allocations`), database CHECKs against negative balances and double expiry, reconciliation
  (`php artisan loyalty:reconcile`, daily job) that reports and audits but never repairs.
- Rewards: free item, amount off or percentage (with cap); stock, per-customer limit, validity, image, hidden or
  archived. Claims deduct at once and issue a 10-character voucher (HMAC + encrypted copy shown only to its owner);
  **Redeem reward** screen (Livewire `RewardRedeemer`) checks then redeems once with the receipt; restricted plans
  still redeem issued vouchers.
- Staff actions with `loyalty.adjust`, a reason and an audit entry: balance adjustments (credit or debit, never below
  zero, max 100,000 units), voiding an unused voucher, reversing a redemption within 7 days (units refunded to their
  lots; an expired share gets a new 30-day lot). Reversing a visit (Phase 09) also reverses its earning, refused
  when the units are already spent.
- Portal: *Loyalty* page (`/r/{slug}/loyalty`) with rewards and claim buttons, *My loyalty* (membership number,
  balance, history, vouchers), private reward voucher page; loyalty card on *My account*.
- Loyalty QR codes (open the loyalty page) and members-only loyalty offers; loyalty earn, reward claim and reward
  redeem engagement events (after commit); data export includes loyalty; erasure voids open vouchers and forfeits
  units.
- Jobs: `ExpireLoyaltyPointsJob` hourly, `ExpireRewardClaimsJob` every 5 minutes, `ReconcileLoyaltyJob` daily at 04:10.
- 3 additive migrations (9 tables), `config/loyalty.php`, rate limiters `loyalty-member` and `loyalty-staff`, media
  purpose `loyalty_reward`, navigation **Loyalty**, 223 Swahili strings, 29 loyalty tests (concurrency on real
  MySQL/MariaDB).

### Changed
- `feature:` middleware accepts several codes (any one opens the route).
- The portal account form helpers moved to the `Customer\Concerns\PortalForms` trait (used by account and loyalty).
- `QrCodeType::Loyalty` and `OfferType::Loyalty` are enabled; `CampaignManagementTest` and `SecurityBoundaryTest`
  assert the new sets.

### Not included
- Tiers, cashback, transfers between customers or restaurants; analytics and feedback (Phase 11).

## Phase 09: Customer identity, verification and verified visits — merged 2026-12-08 (`86dca48`)

### Added
- Customer accounts per restaurant (ADR-0019): sign-in and registration with a one-time 6-digit code by email (only
  with a real mailer) or SMS (adapter only; **no provider integrated**, phone sign-in off); codes stored as HMACs,
  valid 10 minutes, 5 wrong tries, bound to the asking browser, throttled per address and per IP; generic answers
  that never reveal whether an account exists; no passwords.
- Customer sessions in `customer_sessions` (hashed token, HttpOnly cookie scoped to `/r/{slug}`, 30 days idle / 90
  days total, rotated on every verification, ended on sign-out, block or erasure) and the `customer.session`
  middleware; signed single-use form tokens, nonce cookie and Origin checks on every account form.
- Phone and email stored encrypted with a per-restaurant HMAC blind index; birthday as month and day only, set once.
- Consent: privacy notice (required) and personal offers (optional), versioned, append-only, withdrawable at any time.
- *My account* on the portal: visit code, vouchers, details, birthday, personal offers on/off, recent visits,
  download my data (JSON), delete my account; account links in the portal header and footer; sign-in from offers
  with return to the offer.
- **Customers** screens (Livewire `CustomerTable`): search by exact phone or email or name prefix; masked contacts
  unless the member can manage customers; edit, block, unblock, erase, download data; consent history.
- **Visits** screen (Livewire `VisitRecorder`): staff find the customer by the 6-character visit code (or phone/email
  with `customers.view`) and record the receipt number and purchase amount; one visit per receipt and branch,
  idempotent retries, reversal within 7 days; a voucher redemption by a verified customer records the visit itself.
  Scans and page views never count as visits. New permission `visits.record` (branch managers, cashiers).
- Offers: *For verified customers* audience; per-customer limit across phones and browsers (claims lock campaign →
  limits → customer); welcome, returning-customer, birthday and exclusive offers enabled for verified customers who
  allow personal offers; loyalty offers stay disabled. Vouchers, redemptions, scans and events carry the customer.
- Privacy jobs: `CleanupExpiredVerificationCodesJob` hourly (challenges after 24 h, notification logs after 90 days),
  `EraseInactiveCustomersJob` daily at 03:40 (24 months, `CUSTOMER_RETENTION_MONTHS`).
- 3 additive migrations (`customers`, `customer_consents`, `customer_visits`, `customer_verification_challenges`,
  `customer_sessions`, `notification_logs`; restricting `customer_id` FKs on five earlier tables after an orphan
  check); `config/customers.php`; rate limiters `customer-verify-request`, `customer-verify-confirm`,
  `customer-account`; navigation **Visits** and **Customers**; 167 Swahili strings.

### Changed
- The portal now has account POST routes besides the offer claim; `SecurityBoundaryTest` asserts the new set.
- `AuditService::record()` accepts a customer actor (`actor_type = customer`).
- Receipt normalisation moved to `App\Support\Receipt` (shared by redemptions and visits).
- Offers for verified customers, per-customer limits and identity-based offer types, disabled in Phase 08, now work.

### Not included
- Loyalty points, visit stamps and rewards (Phase 10); customer analytics (Phase 11). No SMS provider; no marketing
  messages are sent.

## Phase 08: Promotional campaigns, coupons and redemption — merged 2026-12-08 (`f016b73`)

### Added
- Campaigns (ADR-0018): rewards *percentage* (with an optional cap), *amount off*, *free item* and *buy one get one*;
  occasions *standard*, *happy hour* (day-and-time windows) and *spend and save* (minimum spend); optional eligible
  items or categories, minimum number of items, branches, dates in the restaurant timezone, voucher quota, redemption
  limit, voucher validity, priority and stacking. Welcome, returning, birthday, exclusive and loyalty offers are shown
  but disabled until Phases 09–10; random rewards are excluded. Rules are allowlisted data (`min_spend`,
  `min_eligible_quantity`), enforced by the service and a CHECK constraint.
- Lifecycle draft → scheduled/active → paused ↔ active → ended → archived, with `ProcessCampaignSchedulesJob` every
  minute; settings lock once vouchers exist (texts, end date and a higher quota stay editable); plan limit
  `campaigns.limit` on scheduled, active and paused campaigns, reserved under the restaurant lock. Audit `campaign.*`.
- **Campaigns** screens and the Livewire `CampaignBuilder` (review and rating wording refused, live warning),
  campaign page with what blocks publishing, counts, discounts given, banner upload, public link and offer QR codes.
- Customer offers on the portal: `/r/{slug}/offers`, the offer page and the claim (signed single-use 15-minute token
  bound to a nonce cookie, Origin check, 10 claims a minute per IP), a banner on every portal page when offers run,
  the holder's private voucher page (`?t=` token stored only as a hash; `no-store`, `no-referrer`, `noindex`) and
  "My vouchers" for this browser. One voucher per browser per offer as a convenience; the quota is the real limit.
- Voucher codes: 10 Crockford base32 characters (`XXXXX-XXXXX`), stored as an HMAC hash plus an encrypted copy and the
  last four characters; never logged.
- **Vouchers** screen with the Livewire `CouponValidator` (check, then redeem with receipt number, purchase amount and
  qualifying items; the server computes the discount), masked voucher list and recent redemptions; JSON endpoints
  `POST /coupons/validate` and `/coupons/redeem` with idempotency keys; one non-stackable voucher per receipt; row
  locks and a unique redemption per voucher; reversal by managers and owners within 7 days with a reason (voids the
  voucher). Waiters can check but not redeem.
- Expiry at the earlier of the validity and the campaign end, checked on every use and marked by `ExpireCouponsJob`
  every 5 minutes. Pausing or ending keeps claimed vouchers usable until they expire.
- Offer QR codes (`QrCodeType::Campaign`): open the offer while it runs, otherwise the menu.
- Engagement events `offer_view`, `coupon_claim`, `coupon_redeem` (after-commit events `CouponClaimed`,
  `CouponRedeemed`); campaign banners as public media while the campaign is scheduled or active.
- 3 additive migrations (11 tables, FK `qr_codes_campaign_fk`); `config/campaigns.php`; rate limiters `offer-claim`
  and `coupon-check`; navigation entries **Campaigns** and **Vouchers**; 249 Swahili strings.

### Changed
- Branches used by offers, vouchers or redemptions can no longer be deleted (deactivate them); an item that is the free
  item of an offer can no longer be deleted (archive it).
- The customer portal now has one POST route (the claim); `SecurityBoundaryTest` asserts the new route set.
- While a restricted subscription hides the menu, the holder's voucher pages stay reachable and staff can still
  validate and redeem issued vouchers.

### Not included
- Verified customers, per-customer limits and identity-based offers (Phase 09); loyalty offers (Phase 10); campaign
  analytics dashboards (Phase 11). No messages are sent to customers.

## Phase 07: Dynamic QR codes and mobile customer portal — merged 2026-12-07 (`0a04eb4`)

### Added
- QR codes (ADR-0017): restaurant, branch and table codes with a permanent 20-character random token at `/q/{token}`;
  campaign, loyalty and feedback types shown as "coming later". Destination checks in `QRCodeService` and in the
  database (composite keys, CHECK constraint). Deactivate and reactivate instead of delete; codes for every table of a
  branch in one step (all or nothing). Plan limit `qr_codes.limit` on active codes, reserved under the restaurant row
  lock (also under concurrency). Audit `qr.*`.
- **QR codes** screen with filters and 30-day scan counts; Livewire `QRCodeGenerator` with a live preview; colour
  (4.5:1 contrast with white), logo in the middle, printed label and bilingual caption.
- Exports (`QRCodeExportService`): PNG 512/1024/2048 px, SVG, PDF cards A6/A5 and an A4 sheet of six table codes per
  page for a branch, with a quiet zone of 4 modules and error correction H under the logo; our own minimal PDF writer.
- Mobile customer portal (`/r/{slug}`, `/r/{slug}/menu`, `/r/{slug}/menu/{menu}`, `/r/{slug}/items/{item}`): published
  content only, branch prices and availability, sizes, add-ons, dietary tags and allergens, featured items, search and
  category chips, English/Swahili, restaurant branding, opening hours today, no account, no session. Unknown or
  inactive codes get the same "not available" page; a restricted subscription shows "temporarily unavailable".
- Public images for the portal with a 480 px WebP thumbnail and cache headers.
- `ScanTrackingService`: scans per code, branch, table and device class; visitor sessions from a random cookie stored
  only as a per-restaurant HMAC; visits after 30 idle minutes; menu and item views; no IP address, user agent or
  search words stored; no cookie with Do Not Track or Global Privacy Control; bots ignored; failures never block the
  customer. `QRCodeScanned` after commit with the `RecordScanEngagement` listener.
- `CleanupExpiredVisitorSessionsJob` daily at 03:10; rate limits `qr-scan` (60/min), `portal` (120/min), `downloads`
  (30/min); `config/qr.php`; 3 additive migrations (`qr_codes`, `visitor_sessions`, `qr_scan_events`,
  `engagement_events`); dependency `chillerlan/php-qrcode` ^6.0 (MIT).

### Changed
- Branches and tables with QR codes can no longer be deleted (deactivate them instead).
- Deleting a menu photo also deletes its thumbnail.
- The workspace navigation wraps onto a second row instead of overflowing on narrow desktop screens.
- CI installs `poppler-utils` and `librsvg2-bin` to decode-test the exports.

### Not included
- Offers (`/r/{slug}/offers`) and campaign QR codes (Phase 08); customer identity (Phase 09); loyalty QR codes
  (Phase 10); feedback QR codes and analytics dashboards (Phase 11).

## Phase 06: Digital menu management — merged 2026-12-07 (`a70327d`)

### Added
- Menus (ADR-0016): draft → published → archived, unpublish and restore, delete rules (never the last menu),
  translations (EN/SW), branch assignment, weekly schedules in the restaurant timezone (up to 3 windows a day,
  overnight windows), publish validation with blocking errors and translation warnings, staff-only preview.
- Categories and subcategories (two levels, same menu, no cycles) with ordering by drag-and-drop or arrows, an image,
  translations and an on/off switch.
- Restaurant-wide item library: translations, base price, sizes with their own prices, up to 4 photos, featured
  flag, preparation time, status (active/hidden/archived), duplicate, placement in several categories and menus.
- Modifier groups and options (extra prices; min/max shown as information only), dietary tags (5 defaults per
  restaurant plus custom tags) and the 14 major allergens (seeded, EN/SW).
- Branch prices and availability for items and sizes, a sold-out switch and the **Availability** screen; staff
  limited to some branches manage only those branches.
- `MenuService`, `MenuAvailabilityService`, `MenuPricingService` and companions; after-commit events
  `MenuPublished`, `MenuUpdated`, `MenuItemUpdated`; menu cache per restaurant, branch and locale that expires at
  schedule boundaries.
- Plan limit `menu_items.limit` (non-archived items) enforced under the restaurant row lock; "Menu has items" added
  to restaurant setup; Livewire `MenuBuilder`, `MenuItemForm`, `CategorySorter`, `AvailabilityManager`.
- 5 additive migrations (19 new tables, `menus.archived_at`), `config/menu.php`, media purposes `menu_item` and
  `category`, `MenuReferenceSeeder` (part of `ProductionSeeder`), Swahili translations for every new screen.

### Changed
- Registration also creates the default dietary tags.
- Navigation adds Menus, Menu items and Availability for members with `menus.view`.

### Not included
- Ordering, cart and checkout (out of scope); public menu pages, public image route and QR codes (Phase 07).

## Phase 05: Restaurant profiles, branding, branches and tables — merged 2026-12-07 (`28d12e2`)

### Added
- Restaurant profile (ADR-0015): customer-facing name, description, phone, email, https website and the restaurant
  timezone under **Settings**; social links for Facebook, Instagram, TikTok, X, YouTube and WhatsApp (https on the
  network's own hosts only).
- Branding: logo and cover uploads; main colour and theme on every plan; accent colour, menu layout (list, photo
  grid, compact) and font (system stacks) with the `branding.advanced` plan feature; Livewire `BrandingEditor` with a
  live preview and automatic readable text colour; cached `PublicBranding` DTO for the Phase 07 public menu.
- Safe image uploads (`MediaService`, `config/media.php`): JPEG/PNG/WebP by content up to 5 MB, pixel limits,
  re-encoded to WebP without metadata, private tenant-separated storage, member-only serving
  (`/app/{tenant}/media/{id}`), `throttle:uploads`.
- Branch opening hours: up to 3 periods a day, overnight periods, 24-hour days, date exceptions, all in the
  restaurant timezone, with an "open now" indicator.
- Restaurant tables per branch: single and range creation, edit, activate/deactivate, delete; numbers unique per
  branch regardless of case, including under concurrent requests.
- Branch location (latitude/longitude) with an "Open in maps" link.
- **Restaurant setup** page and dashboard checklist driven by `PublishReadinessService` (blocking and recommended
  items; later phases add their own).
- Tables `media_assets`, `restaurant_profiles`, `restaurant_branding`, `restaurant_social_links`, `branch_hours`,
  `branch_hour_exceptions`, `restaurant_tables` (4 additive migrations); `MEDIA_DISK`, `MEDIA_MAX_UPLOAD_KB` in
  `.env.example`; Swahili translations for every new screen.

### Changed
- Registration also creates the restaurant profile and default branding (same transaction as the branch and draft
  menu); older restaurants get them on first use.
- A branch that has tables cannot be deleted.
- Navigation adds Restaurant setup, Branding and Settings for members with `settings.manage` / `branding.manage`.

## Phase 04: Subscription plans, billing and features — merged 2026-12-07 (`acf2219`)

### Added
- Plans and features (ADR-0014): tables `subscription_plans`, `subscription_plan_prices`, `features`, `plan_features`; 13 features
  (`config/features.php`); proposed Starter / Business / Premium plans (TZS 20,000 / 50,000 / 100,000 a month,
  unvalidated) seeded idempotently by `BillingCatalogSeeder` (part of `ProductionSeeder`).
- Platform → Plans: Livewire plan builder (name, code, description, public/active, trial days, prices per billing
  cycle, feature switches and limits); a plan with subscribers keeps its code.
- Subscriptions (`tenant_subscriptions`): trial, active, grace (7 days), restricted; renew, cancel at period end,
  resume, upgrade (pro-rated invoice, switch on payment), downgrade (scheduled for the period end), platform plan
  change and extension. Status is computed from dates; the hourly `ProcessSubscriptionsJob` records it.
- Invoices (`invoices`, `invoice_items`, numbered `MP-YEAR-000001`) and manual payments (`payments`): restaurant
  payment notices, platform confirm/reject/record, void; duplicate references and resubmitted forms are refused.
  No payment gateway and no automatic charges.
- Restaurant → Subscription: plan, status, usage against limits, invoices, payment instructions, plan change,
  renew, cancel/resume (owner); invoice page with payment notice form.
- Platform → Subscriptions, Invoices, Payments; payment instructions under Settings; subscription card on each
  restaurant; plan choice on `/register` and on platform-created restaurants (trial or paid start).
- `subscription.active` and `feature:` middleware; plan limits on branches and employees (open invitations count)
  enforced under a restaurant row lock; recovery screens stay reachable while restricted.
- Reminder emails 7/3/1 days before the period ends and on expiry (`SendSubscriptionRemindersJob`, daily).
- Commands `mezaplus:billing:backfill` (trial for existing restaurants) and `mezaplus:billing:process`.
- Permissions `platform.plans.view`, `platform.plans.manage`, `platform.billing.view`, `platform.billing.manage`;
  `throttle:billing`; `BILLING_*` settings in `.env.example`; Swahili translations for all new screens and emails.

### Changed
- `/pricing` shows the live public plans (labelled proposed) instead of `config/marketing.php`.
- Workspace routes outside the recovery set require an active subscription.

## Phase 03: Employees, roles and branch access — merged 2026-12-07 (`20de7dc`)

### Added
- Employees (`/app/{tenant}/employees`): invite by email or add directly (existing accounts join at once; new emails
  get an account and a set-password link), edit roles, branch access and details, deactivate/reactivate with
  immediate revocation, search and filters, recent access changes (ADR-0013).
- Invitations: 32-byte token emailed once and stored only as SHA-256; 7-day expiry (`TENANCY_INVITATION_TTL_DAYS`),
  single use under a row lock, bound to the invited email, re-send (new token, limited) and revoke; acceptance
  re-checks the inviter's current authority. Works for people who already belong to another restaurant.
- Custom restaurant roles (create, edit, clone system roles, delete when unused); system roles read-only.
- Branch access: `branch_scope` (all/selected) and `membership_branches`; `tenant.permission:` and `tenant.branch`
  middleware; branch-aware `TenantAccessService::can()`.
- No privilege escalation (`AccessAuthority`): only roles/branches within the actor's own authority, only members
  below the actor, never the owner or oneself; `subscription.manage` is owner-only.
- Ownership transfer (password + typed slug, tenant row lock, old owner becomes Manager); exactly one owner, who can
  never be deactivated or demoted.
- Basic branch management: create, edit, activate/deactivate, change primary, delete unused non-primary branches.
- Platform → Users: search, account details, suspend/reactivate (Owner/Administrator), grant/revoke platform roles
  (Owner). New permissions `platform.users.view`, `platform.users.manage`, `platform.roles.manage`.
- Tables `membership_branches`, `employee_profiles`, `employee_invitations`; columns on `tenant_memberships`
  (`public_id`, `branch_scope`, `deactivated_at/by`) and `roles.public_id` (additive, backfilled).
- Every access change is written to the activity log; Swahili translations for all new screens and emails.

### Changed
- Completing a password reset marks the email address verified (the link proves the mailbox).
- Security headers keep a stricter `Referrer-Policy` set by a controller (invitation pages use `no-referrer`).
- Workspace routes use `tenant.permission:` instead of `can:`.

## Phase 02: Multi-tenancy and onboarding — merged 2026-12-06 (`ea5a236`)

### Added
- Shared-database tenancy (ADR-0011): `TenantContext`, fail-closed `BelongsToTenant` scope, `ResolveTenant`,
  `EnsureTenantMembership`, `EnsureTenantActive` middleware, tenant-aware Livewire components and queued jobs,
  tenant-prefixed cache keys.
- Tables: `tenants`, `tenant_settings`, `permissions`, `roles`, `role_permissions`, `platform_user_roles`,
  `tenant_memberships`, `membership_roles`, `branches`, `menus`, `activity_logs` (additive migrations).
- Self-service restaurant registration at `/register` (rate-limited, honeypot, reserved slugs, live slug suggestion);
  one transaction creates the restaurant, settings, owner membership, "Main Branch" and a draft "Main Menu"
  (ADR-0012). New restaurants start pending until approved (`TENANCY_REQUIRES_APPROVAL`).
- Platform → Restaurants: searchable list, details, approve/activate/suspend/archive (row-locked, audited) and
  platform-created restaurants for new or existing owner accounts.
- Restaurant workspace `/app/{slug}` with dashboard and setup checklist; "My restaurants" and a restaurant switcher.
- Permission catalogue (6 platform + 47 restaurant permissions) with 3 platform and 9 restaurant system roles.
- Append-only activity log (`AuditService`).
- Commands `mezaplus:platform:role` and `mezaplus:platform:bootstrap-owners`; `mezaplus:create-platform-admin --role`.

### Changed
- Platform access now comes from platform roles (ADR-0010). `MEZAPLUS_PLATFORM_OWNER_EMAILS` no longer grants
  access; run `mezaplus:platform:bootstrap-owners` once when upgrading (ADR-0005 superseded).
- Marketing "Register" calls to action open `/register`. Pagination uses the Bootstrap 5 theme.

## Phase 01: Application foundation — merged 2026-12-06 (`7c41166`)

### Added
- Laravel 13.45.0 application with Livewire 4.4.11 (Alpine bundled once), Tabler 1.8.1 / Bootstrap 5, Vite 8.
- Four layouts: marketing, platform, tenant (workspace), customer; responsive navigation; light/dark/system theme
  persisted in cookie and user profile.
- Marketing site: home, features (marked "coming soon"), indicative pricing (TZS), demo request, FAQ, contact.
- Contact/demo inquiry form (Livewire) stored in `contact_inquiries`, emailed to the support address after commit;
  honeypot and per-IP rate limit.
- Authentication: login/logout, throttling, password reset (enumeration-safe), email verification, password
  confirmation, suspended-user handling; profile (details, password, language/theme preferences).
- English and Swahili translations (UI, validation, auth, password reset and verification emails).
- Platform area (`/platform`) with interim owner allow-list (ADR-0005) and editable public contact details
  (`platform_settings`), plus `mezaplus:platform:contact` command.
- `mezaplus:create-platform-admin` command (interactive password, no hard-coded credentials).
- Custom 401/403/404/419/429/500/503 pages with context-aware, safe return links.
- Security headers, request IDs, UTC storage with Africa/Dar_es_Salaam display, TZS money formatting.
- Idempotent `ProductionSeeder`; CI on MySQL 8.0 and MariaDB 10.11, Pint, Vite build, Composer/npm audit.
- Project documentation, ADRs and phase records.
