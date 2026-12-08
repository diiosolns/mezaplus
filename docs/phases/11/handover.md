# Phase 11 handover

- **Base:** `main` @ `6ed61cf` (Phase 10 merged, PR #12)
- **Branch:** `phase/11-analytics` (head SHA reported at Gate A and in the PR)
- **Status:** merged — PR [#13](https://github.com/diiosolns/mezaplus/pull/13), head `16f61cf`, merge `2ab348e` (2026-12-08).

## Completed
- **Analytics:** a metric catalogue with definitions, denominators and cohort windows; daily figures per restaurant,
  branch and dimension (QR code, menu, category, item, offer, reward, unit type) for the restaurant's local day,
  rebuilt from the source tables in one transaction under a lock (hourly job for today and yesterday, daily job for
  3 days plus corrected older days, `analytics:rebuild`). Scans, unique visitors, portal sessions and verified
  visits are separate figures; a scan is never a visit. "Verified purchase value" and "Discounts given" replace
  revenue and are never added together.
- **Reports:** workspace dashboard (7/30 days) and the Reports page (period, branch, offer filters; advanced
  modal; daily figures, offers, menu items, QR codes, branch comparison, staff activity, loyalty, subscription
  history); plan limits (Starter 90 days, no export; `analytics.advanced` for more); branch scope.
- **Exports:** CSV, Excel and PDF without new packages; formula protection; up to 5,000 rows at once, larger
  CSV/Excel queued into private storage for the requester only, deleted after 24 hours; permission, plan and branch
  scope checked again in the job; audited.
- **Feedback:** portal form (rating, comment, branch; anonymous or signed in) with form tokens, Origin check, rate
  limit and one per browser or customer per branch and day; inbox with filters, replies, hide/restore/archive;
  consented reply e-mails; review links on the thank-you page for every rating (no review gating, no rewards);
  feedback QR; retention after 24 months; erasure empties comments.
- **Platform operations:** six platform permissions; dashboard figures and analytics without customer data;
  announcements (audience, schedule, dismissal); support tickets (restaurant and platform sides, audited access);
  audit log screens (platform and restaurant); scheduler heartbeat, overdue tasks, queue backlog and failed jobs
  (retry/delete audited); e-mail templates in English and Swahili; notifications queued after commit.

Details: implementation.md and ADR-0021 (decisions, invariants, deviations).

## Fixed while testing in the browser
1. **Portal form pages refused real browser submissions** (403). The shared portal-forms helper sent
   `Referrer-Policy: no-referrer`, under which browsers post the page's own forms with `Origin: null`. This also
   affected the account sign-in and the loyalty join/claim forms already on `main` (Phases 09–10). Those pages now
   send `same-origin`. The HTTP tests had passed because they set the Origin header themselves; the feedback and
   verification tests now assert the header.
2. **Branch figures with several codes or items** made the aggregation fail (duplicate key) on any real day with
   more than one QR code, menu item or category viewed in a branch. Fixed and covered by
   `AnalyticsAggregationTest::test_a_branch_figure_adds_up_several_codes_and_items` (fails on the old code).
3. The advanced filter dialog opened on page load and could not be closed; filled stars were invisible (icon
   missing from the font).

## Dependencies introduced
None. Excel export uses PHP's `zip` extension if present; without it the Excel option is refused with a message.

## Migration and rollback
**Upgrade** (docs/deployment.md, "Upgrading a Phase 10 installation to Phase 11"):
1. Back up the database and `APP_KEY`.
2. Deploy; `php artisan migrate --force` — 3 additive migrations (11 new tables, no existing table changed).
3. `php artisan db:seed --class=ProductionSeeder --force` (adds the six platform permissions to the platform roles).
4. `php artisan analytics:rebuild 2026-01-01 $(date +%F)` to fill past figures (category views and offer impressions
   start at zero before Phase 11; unique visitors older than 90 days are not recoverable).
5. `php artisan optimize`; the scheduler adds 4 tasks (hourly :07, daily 02:20, export cleanup :37, feedback
   retention 04:30). Check **Platform → Health** after an hour.

**Rollback:** without real data `php artisan migrate:rollback --step=3`; with real feedback or tickets restore the
backup and redeploy the Phase 10 code. Analytics rows can always be rebuilt.

## Local verification
```bash
git checkout phase/11-analytics
composer install && npm ci && npm run build
php artisan migrate && php artisan db:seed --class=ProductionSeeder
DB_USERNAME=... DB_PASSWORD=... php vendor/bin/phpunit            # expect OK (all tests)
php vendor/bin/phpunit tests/Feature/Analytics tests/Feature/Feedback tests/Feature/Platform/PlatformOperationsTest.php
php artisan analytics:rebuild $(date -d '-30 days' +%F) $(date +%F)
php artisan serve
```

To try it manually (a restaurant on Business or Premium):
1. Scan a table code on a phone, open a category and an item; **Reports** shows the scan after
   `analytics:rebuild` (or the next hourly run), with the definition behind each ⓘ.
2. **Reports → Advanced**: tick one branch; **Export → CSV**: the file holds only that branch.
3. Phone: `/r/{slug}/feedback`, give 2 stars and a comment; the thank-you page shows the review links all the same.
4. **Feedback**: open it (status *Read*), reply, hide another as spam; the average excludes hidden feedback.
5. **Support → Ask the MezaPlus team**; as a platform support user open **Platform → Support**, reply; the
   restaurant's **Audit log** shows that support viewed the ticket.
6. **Platform → Announcements**: publish one for owners; dismiss it in the workspace.
7. **Platform → Health** lists every scheduled task with its last run.

## Known issues and follow-ups
1. **Queue dependency:** figures, large exports and e-mails depend on the scheduler and queue crons; the health page
   shows overdue tasks and the backlog.
2. **Unique visitors** for ranges over 90 days are shown as visitor-days (sessions are deleted after 90 days).
3. **Per-restaurant e-mail templates**, ticket attachments and impersonation are not included (ADR-0021).
4. **Backups** and their monitoring are not included (Phase 12).
5. **Inherited:** no SMS provider; SMTP needed for e-mail sign-in; no page CSP; trusted proxies for production; owner
   MFA in Phase 12; merged remote branches `phase/01`–`phase/10` to delete in the GitHub UI.

## Phase 12 (QA, security, deployment and pilot) prerequisites (not implemented)
SRS §12 ("Reliability: automated database and media backups, restoration tests, error and job monitoring"), §13
(`DatabaseBackupJob`, hosting dependent), §14 (acceptance: "Migrations work on target hosting; both languages work;
mobile rendering; backup restoration; subscription limits enforced server-side"), §15 (phase 12 "QA and pilot":
security, deployment, documentation; pilot acceptance; pilot with 3–5 restaurants, menu setup, QR printing,
employee training, campaign configuration; measure engagement, verified repeat visits and willingness to pay).

- **Merge:** Phase 11 merged to `main`, CI green on MySQL 8.0 and MariaDB 10.11.
- **Owner decisions needed:**
  1. production host (cPanel plan, PHP 8.3+, MySQL 8 or MariaDB 10.6+, `zip` extension, cron access) and domain;
  2. backups: method (host snapshots vs `mysqldump` + media archive job), frequency, off-site location, retention
     and who runs a restore test;
  3. error monitoring (log e-mail vs an external service — any external service needs approval and a DPA);
  4. owner MFA (deferred from Phase 03): method and whether it is required for platform users;
  5. Content-Security-Policy for staff and portal pages, and trusted proxies;
  6. SMTP provider for production e-mail; SMS provider (still none);
  7. final pricing, VAT/TRA wording, payment gateway (Snippe sandbox first; live charges need separate approval);
  8. PDPA 2022 compliance review (visitor cookie, privacy notice, retention, feedback);
  9. pilot: which 3–5 restaurants, their plans and trial terms, success measures (from the Phase 11 reports:
     scans, unique visitors, verified repeat customers, redemptions, feedback), support hours.
- **Data and tools ready:** Phase 11 reports and exports for pilot measurement; `/platform/health` for job
  monitoring (extend with a backup task); `scheduled_task_runs` for any new scheduled task; `analytics:rebuild`
  after data corrections; the audit log screens.
- **QA to plan:** a security review of all routes (authorization matrix, rate limits, uploads, CSRF/Origin), the
  browser walkthrough of every portal form in Chromium and Safari (the Referrer-Policy issue above was only visible
  in a real browser), load checks on shared hosting (aggregation and exports chunked, no Redis), accessibility and
  Swahili review by a native speaker, a restore test from backup, and the deployment runbook tried on the target host.
- **Rules to keep:** no production deployment, real messages or live charges without separate approval; additive
  migrations only.

## Pending integration tests (Phase 12)
| Test |
|---|
| Backup and restore of the database and media on the target host, then `analytics:rebuild` matches the figures. |
| Every portal form submitted from a real mobile browser (Chromium and Safari): sign-in, join, claim, offer claim, feedback. |
| Scheduler and queue crons on cPanel: every task in `config/operations.php` reports success on `/platform/health`. |
| Owner MFA (once decided): enrolment, recovery and enforcement for owners and platform users. |
