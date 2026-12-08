# Phase 11: Analytics, feedback and platform operations

Implements MezaPlus Phase 11 per SRS v1.0 §03, §07.5, §07.8, §08–§13 (analytics, feedback and platform operations).
Base: `main` @ `6ed61cf`. Decisions, invariants and deviations are recorded in ADR-0021 (owner approved all 22).

## Summary
- **Analytics:** `MetricCatalog` with definitions, denominators and cohort windows; `AnalyticsService` rebuilds a
  restaurant's local day from the source tables in one transaction under a lock (hourly and daily jobs,
  `analytics:rebuild`), per branch and dimension. Scans, unique visitors, portal sessions and verified visits stay
  separate; a scan is never a visit. Money shows as "verified purchase value" and "discounts given", never revenue.
- **Reports:** workspace `DashboardMetrics`; `AnalyticsDashboard` with period/branch/offer filters, advanced modal,
  branch comparison, staff activity, loyalty units, reward fulfilment and subscription history; Starter 90 days,
  `analytics.advanced` for more; branch scope.
- **Exports:** CSV/Excel/PDF with own writers (no new packages), formula protection, 5,000 rows at once, larger
  exports queued into private storage for the requester only, kept 24 hours, access re-checked in the job, audited.
- **Feedback:** portal form (anonymous or signed in, token + Origin, rate limit, one per day), inbox with replies and
  moderation, consented reply e-mails, review links shown for every rating (no gating, no rewards), feedback QR,
  24-month retention.
- **Platform operations:** six platform permissions; dashboard and analytics without customer data; announcements;
  support tickets with audited access; audit log screens; scheduler heartbeat, overdue tasks, backlog and failed jobs;
  EN/SW e-mail templates; notifications queued after commit and honouring consent.
- **Schema:** 3 additive migrations — 11 new tables, no existing table changed. No new dependencies.

## Fixes found in the browser walkthrough
- **Portal forms refused in real browsers (403), including the Phase 09–10 account and loyalty forms already on
  `main`:** the pages sent `Referrer-Policy: no-referrer`, so browsers posted with `Origin: null`. Now
  `same-origin`; header assertions added (the HTTP tests had set Origin themselves).
- Aggregation failed with a duplicate key when a branch had several codes/items on one day; fixed, regression test
  verified to fail on the old code.
- Advanced filter dialog open on load; invisible filled stars.
- CI (MySQL 8.0): the e-mail template tenant key used `ON DELETE CASCADE` on the base column of a stored generated
  column, which MySQL 8 refuses; now `RESTRICT` like the other tenant keys.

## Evidence
- `phpunit`: **OK (660 tests, 9,062 assertions)** on MariaDB 10.11, random order (42 new tests, including real-MariaDB
  concurrency tests with a second connection).
- Pint clean; `composer validate --strict` OK; Composer and npm audits clean; `npm run build` OK; lockfiles unchanged.
- Throwaway DB: fresh migrate (47 migrations), seeding twice, rollback of the 3 migrations and re-apply; dev data
  upgraded from the Phase 10 schema and 32 days rebuilt.
- `route:cache`, `config:cache` OK; the 4 new tasks in `schedule:list`.
- Screenshots: `docs/phases/11/screenshots/` (19). Full report: `docs/phases/11/test-report.md`.

## Upgrade note
Back up the database and `APP_KEY`; deploy; `php artisan migrate --force`;
`php artisan db:seed --class=ProductionSeeder --force`; `php artisan analytics:rebuild 2026-01-01 $(date +%F)`;
`php artisan optimize`; keep the scheduler and queue crons; check **Platform → Health**.

## SRS deviations for review (ADR-0021)
1. Extra tables `report_exports`, `scheduled_task_runs`, `platform_announcement_dismissals`.
2. Extra columns (public ids, generated keys, dedupe key, moderation and notification timestamps, etc.).
3. The audit table stays `activity_logs`; "audit_logs" names the permission and screens.
4. Retention anonymises feedback after 24 months instead of deleting it.
5. Extra routes: category beacon, feedback thanks, review links, export download, announcement dismissal, failed job
   retry/delete, e-mail templates.

## Risks
- Figures, large exports and e-mails depend on the scheduler and queue crons (shown on the health page).
- Unique visitors over 90 days are visitor-days (visitor sessions are deleted after 90 days).
- Excel needs the PHP `zip` extension (refused with a message otherwise).
- MySQL 8.0 / PHP 8.4 run in CI only; Safari not tested.

## Not included
- Backups and their monitoring, owner MFA, CSP, pilot (Phase 12; prerequisites in `docs/phases/11/handover.md`).
- Per-restaurant e-mail templates, ticket attachments, impersonation.
- No deployment, no messages to customers, no charges.

🤖 Generated with [Claude Code](https://claude.com/claude-code)

https://claude.ai/code/session_011mrd7brQZL2ovXrDYbacDT
