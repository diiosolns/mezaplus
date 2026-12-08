# ADR-0021: Analytics, feedback and platform operations

- Status: Accepted. The owner approved all 22 Phase 11 decisions on 2026-12-08 ("approved all").
- Scope: SRS §03 (modules), §07.5 (`platform_settings`, `platform_announcements`, `support_tickets`,
  `support_ticket_messages`), §07.8 (`analytics_daily`, `customer_feedback`, `feedback_responses`, `review_links`,
  `notification_templates`), §09 (routes), §10 (AnalyticsService, AuditService; DashboardMetrics,
  AnalyticsDashboard), §11 (plan features `analytics.advanced`, `reports.export`), §12 (security and privacy),
  §13 (scheduled jobs).

## Context

Phases 07–10 record QR scans, portal sessions and views, vouchers, verified visits and a loyalty ledger. Restaurants
need figures they can trust, and the platform needs operating screens. A scan is not a visit, a voucher's
purchase amount is not "revenue", and visitors cannot be added up across days. Hosting is cPanel without Redis
(ADR-0001); jobs run from the scheduler and a database queue. No new Composer or npm packages.

## Decision

1. **Metric catalogue.** `App\Support\Analytics\MetricCatalog` lists every stored metric with a label and a
   definition shown next to the figure: QR scans, unique visitors, portal sessions, menu/category/item views, offer
   impressions and views, vouchers claimed/redeemed/expired, discounts given, new verified customers, verified
   visits, customers with a verified visit, verified purchase value, loyalty units (earned, spent on rewards,
   refunded, expired, adjusted in/out, reversed, forfeited, outstanding), rewards claimed/fulfilled/expired/
   cancelled, feedback count and rating sum. Two new portal events feed it: `category_view` (a tap on a category
   chip, sent with `navigator.sendBeacon`, same-site only) and `offer_impression` (one per offer shown in the list).
2. **Visitors and repeat customers.** Unique visitors are stored per day. For a range of up to 90 days (the
   visitor-session retention, `qr.visitor_days`) the report counts distinct visitors live from
   `engagement_events`; for older ranges it shows "visitor-days" (the daily figures added up) and says so. A repeat
   customer is one with 2 or more verified visits in the period; rates always show their denominator
   ("12 of 40 customers"). Periods: 7/30/90 days or custom dates.
3. **Days, reruns and idempotency.** A day is the restaurant's local calendar day (`tenants.timezone`, default
   Africa/Dar_es_Salaam), converted to a UTC range for the source queries. `AnalyticsService::aggregateDaily()`
   recomputes the whole day from the source tables and, under a cache lock per restaurant and day, deletes and
   re-inserts its rows in one transaction; only non-zero values are stored. The hourly job covers today and
   yesterday; the daily job the last 3 days plus any older day changed in the last 26 hours (a reversal, hidden
   feedback or an erased comment). `analytics:rebuild {from} {to} {--tenant=}` recomputes a range by hand.
   Rows: `(tenant, date, metric, branch_key, dimension)` is unique; `branch_key` 0 is the whole restaurant (it also
   counts rows without a branch). Dimensions: `qr:{id}`, `menu:{id}`, `category:{id}`, `item:{id}`,
   `campaign:{id}`, `reward:{id}`, `points`/`stamps`.
4. **Money.** The word "revenue" is not used. "Verified purchase value" is the sum of `customer_visits.purchase_amount`
   of recorded (not reversed) visits; "Discounts given" is the sum of `coupon_redemptions.discount_amount` of
   redemptions that were not reversed. A voucher redeemed by a verified customer creates one visit with the same
   receipt, so its purchase is counted once (from the visit); an anonymous voucher's purchase amount is not a
   verified purchase. Amounts are summed in integer cents (`App\Support\Money`).
5. **Plans and permissions.** Every plan gets the dashboard and the reports page for the last 90 days. The
   `analytics.advanced` feature adds branch comparison, staff activity, the advanced filter modal (several branches)
   and periods older than 90 days (up to 366 days at a time). Exports need the `reports.export` feature and the
   `reports.export` permission; the subscription history also needs `subscription.view`. Reports need
   `reports.view`. Feedback works on every plan, and also while a restricted subscription hides the menu.
6. **Branch scope.** Branch-limited staff only see their branches (their figures are the sum of their branch rows);
   restaurant-wide totals, including the outstanding loyalty balance, are shown only to all-branch staff.
7. **Export formats without new packages.** CSV is written by `CsvWriter` (UTF-8 BOM, RFC 4180) with
   formula-injection protection: a text cell that starts with `=`, `+`, `-`, `@`, a tab or a carriage return gets a
   leading apostrophe; plain numbers (also `-5`, `-1,200`) are left alone. Excel files are written by
   `XlsxWriter` with ZipArchive (inline strings, the same protection). PDF uses the Phase 07 `PdfDocument` writer
   (`PdfTableWriter`, landscape A4, repeated header).
8. **Large exports.** Up to `operations.export_sync_rows` (5,000) rows download at once. Larger CSV/Excel exports
   are queued (`GenerateReportExportJob`) into private storage `exports/{tenant}/{public_id}.{ext}`; PDF is
   refused above that size, and so is anything above 200,000 rows; at most 3 exports per person may be pending.
   The job checks permission, plan and branch scope again. The file is for the requester only (anyone else, even an
   owner, gets 404), is sent `no-store, private`, expires after 24 hours and is deleted by the hourly cleanup.
   Exports contain aggregates only (no customer names or contacts). Exporting, queueing and downloading are audited.
9. **Feedback submission.** `/r/{slug}/feedback`: rating 1–5, comment up to 1,000 characters (control characters
   removed), optional branch. Anonymous or signed in. Signed single-use form token bound to a nonce cookie plus a
   same-site Origin check (the Phase 09 `PortalForms`), rate limit per IP (10 an hour), and one feedback per
   browser or customer, branch and local day (HMAC dedupe key, unique per restaurant). Feedback is private to the
   restaurant: it is never published or shown to other customers. Pages are `no-store` and `noindex`.
10. **Moderation and replies.** Statuses new → read (opened) → responded, plus hidden (spam) and archived; hidden
    and archived can be restored. Replying, hiding, restoring and archiving need `feedback.respond` within branch
    scope and are audited. A reply shows on the customer's account page. It is e-mailed only when the customer
    ticked "E-mail me a reply" and their address is verified; the e-mail is queued after commit and logged in
    `notification_logs` (masked address).
11. **Review links** (`review_links`): Google, Tripadvisor, Facebook or other; https only, public host, at most 10
    per restaurant; for the whole restaurant or one branch; managed with `settings.manage`. They are shown on the
    thank-you page to everyone, whatever the rating. There is no review gating and no reward for feedback or reviews.
12. **Feedback QR.** The QR type `feedback` is enabled: restaurant-wide or one branch (never a table); it opens
    `/r/{slug}/feedback` and stays reachable while the menu is hidden.
13. **Platform permissions** (production seeder syncs them): `platform.analytics.view`,
    `platform.announcements.manage`, `platform.support.view`, `platform.support.manage`, `platform.health.view`,
    `platform.jobs.manage`. Owner: all. Administrator: all except `platform.jobs.manage`. Support: the two support
    codes and `platform.health.view`.
14. **Platform dashboard and analytics.** Restaurants by status; subscriptions by plan and status; "Contracted
    monthly value" (monthly price of active and grace subscriptions, trials excluded) and "Confirmed payments this
    month" (display time zone) are shown separately and never added together. Usage comes from `analytics_daily`.
    No customer data is shown.
15. **Announcements.** Plain text (escaped, line breaks kept); audience all, restaurant owners, or chosen plans;
    show-from and optional show-until; draft → published → archived (scheduled = published with a future start).
    Shown as a banner in the restaurant workspace; each user can dismiss it.
16. **Support tickets.** Owners and members with `settings.manage` open tickets and reply; every member of the
    restaurant can read them. Platform support (`platform.support.manage`) replies, assigns, sets priority and
    status. Text only, no attachments and no impersonation. A platform user opening a ticket or a restaurant's page
    is recorded in that restaurant's audit log (`support.ticket_viewed`, `support.tenant_viewed`).
17. **Audit log screens.** Platform: all entries (`platform.audit.view`). Restaurant: its own entries only
    (`audit_logs.view`). Filters: restaurant (platform only), action prefix, person, dates. `activity_logs` stays
    append-only.
18. **Job health.** `scheduled_task_runs` records, per configured task, when the scheduler queued it and how the
    worker finished (success/failure, duration, short error). A task is overdue when it has not succeeded within
    twice its interval plus 10 minutes. The health page also shows the queue backlog (warning after 15 minutes)
    and failed jobs (class, queue, time and the first line of the error; the payload is never shown). Retry and
    delete need `platform.jobs.manage` and are audited. Backups are left to Phase 12.
19. **Notification templates.** Events: feedback received (to staff who may reply; can be switched off per
    restaurant), feedback reply (to the customer, with consent), new support ticket and support reply. Platform
    templates in English and Swahili with built-in text as a fallback; placeholders in braces, plain text, values
    cleaned. Per-restaurant templates are postponed (the table already allows them). All are queued after commit;
    nothing here is marketing.
20. **Staff activity** (Advanced analytics plus `reports.view`, within branch scope): per staff member, visits
    recorded, vouchers redeemed, rewards handed over; loyalty adjustments and audited actions only for all-branch
    staff. Counted from existing records.
21. **Retention.** Analytics rows are kept indefinitely (they hold no personal data). Feedback older than 24 months
    keeps its rating, branch and date; the comment, replies and every link to a person (customer, browser, dedupe
    key) are removed. Erasing a customer empties their comments and keeps the ratings. Export files are deleted
    after 24 hours.
22. **Screens.** Workspace dashboard `DashboardMetrics` (7/30 days); Reports page `AnalyticsDashboard` (period,
    branch and offer filters, advanced modal, tables and exports); subscription history from the invoices.

### Invariants

- `analytics_daily`: unique `(tenant_id, metric_date, metric_code, branch_key, dimension_key)`; composite
  `(tenant_id, branch_id)` foreign key; values DECIMAL(18,2).
- `customer_feedback`: CHECK rating 1–5, known status, hidden exactly when `hidden_at` is set, and a reply by
  e-mail only with a customer; unique `(tenant_id, dedupe_key)`; composite FKs to branch and customer; replies
  reach their feedback through a composite FK.
- `review_links`: CHECK provider and status values and a URL starting with `https://`.
- `report_exports`: CHECK known status and format; a ready export has a file and a completion time.
- `support_tickets`: CHECK status and priority, closed exactly when `closed_at` is set;
  `support_ticket_messages`: CHECK author side; both with composite tenant FKs.
- `platform_announcements`: CHECK status and audience, `ends_at > starts_at`, published ones have `published_at`;
  one dismissal per announcement and user.
- `notification_templates`: CHECK channel `mail` and locale `en`/`sw`; unique `(tenant_key, channel, event_code,
  locale)`.

### Deviations from the SRS (approved)

- Extra tables: `report_exports` (queued exports), `scheduled_task_runs` (job heartbeat),
  `platform_announcement_dismissals`.
- Extra columns: `analytics_daily.branch_key` (generated) and `computed_at`; feedback `public_id`, `visitor_id`,
  `qr_code_id`, `wants_reply`, `locale`, `dedupe_key`, read/responded/hidden fields, `comment_erased_at`; response
  `public_id`, `notified_at`; review link `public_id`, `label`, `sort_order`; announcement `public_id`,
  `plan_codes`, `created_by`, `published_at`; ticket `public_id`, `last_message_at`, `closed_at`; message
  `author_side`; template `tenant_key`, `updated_by`.
- The audit table remains `activity_logs` (ADR-0011); the SRS "audit_logs" names the permission and screens.
- Retention anonymises feedback older than 24 months instead of deleting the row, so past reports do not change.
- Extra routes: category beacon, feedback thanks page, review links and feedback settings, report export download,
  announcement dismissal, platform health retry/delete and e-mail templates (see docs/routes.md).

## Consequences

- Figures can always be rebuilt from the source tables; a correction to an older day is picked up the next night.
- Rebuilding a day older than 90 days gives fewer unique visitors than before (visitor sessions are deleted after
  90 days); the command warns about it.
- Category views and offer impressions start at zero for days before Phase 11.
- Exports depend on the queue worker for large files; the health page shows when it stalls.
- Per-restaurant e-mail templates, attachments on tickets and backups need a later ADR.
