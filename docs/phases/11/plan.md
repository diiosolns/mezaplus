# Phase 11 plan: Analytics, feedback and platform operations

- **SRS:** §03 (analytics, feedback, platform operations), §07.5 and §07.8 (`analytics_daily`, `customer_feedback`,
  `feedback_responses`, `review_links`, `platform_announcements`, `support_tickets`, `support_ticket_messages`,
  `platform_settings`, `notification_templates`, `activity_logs`), §08 (permissions), §09 (routes), §10
  (AnalyticsService, AuditService, DashboardMetrics, AnalyticsDashboard), §11 (screens, plan features), §12
  (security, privacy), §13 (scheduled jobs).
- **Base:** `main` @ `6ed61cf` (Phase 10 merged, PR #12).
- **Branch:** `phase/11-analytics`.
- **Decisions:** before implementation the owner was asked 22 questions (metric catalogue, unique visitors, repeat
  customers, day boundaries and reruns, money wording, plans, branch scope, export formats and size, feedback,
  moderation, review links, feedback QR, platform permissions, dashboard, announcements, support, audit, job health,
  templates, staff activity, retention, screens). The owner approved all 22 recommendations on 2026-12-08. They are
  recorded in [ADR-0021](../../decisions/ADR-0021-analytics-feedback-and-platform-operations.md) with the
  invariants and the approved deviations.
- **Acceptance (phase prompt):** aggregates reconcile to source data, reruns idempotent, filters/exports scoped,
  feedback safe, no scan-as-visit, no misleading revenue, platform operations authorized, scheduled jobs tested.

## Scope
1. **Schema (additive, 3 migrations):** analytics (`analytics_daily`, `report_exports`), feedback
   (`customer_feedback`, `feedback_responses`, `review_links`), platform operations (`platform_announcements` and
   dismissals, `support_tickets`, `support_ticket_messages`, `notification_templates`, `scheduled_task_runs`).
2. **Analytics:** `MetricCatalog` with definitions and denominators; `AnalyticsService::aggregateDaily()` per local
   day, delete and reinsert in one transaction under a lock; hourly and daily jobs; `analytics:rebuild`; two new
   portal events (category views, offer impressions).
3. **Reports:** `ReportService`, `DashboardMetrics`, `AnalyticsDashboard` (period, branch, offer filters, advanced
   modal), branch comparison, staff activity, loyalty and reward figures, subscription history; CSV/XLSX/PDF writers
   without new packages; queued large exports in private storage, kept 24 hours.
4. **Feedback:** portal form (anonymous or signed in), inbox with moderation and replies, consented reply e-mails,
   review links on the thank-you page for everyone, feedback QR, retention.
5. **Platform operations:** 6 platform permissions, dashboard figures, analytics, announcements, support tickets
   with audited access, audit log screens (platform and restaurant), scheduler heartbeat, failed jobs, e-mail
   templates; notifications queued after commit and honouring consent.
6. **Tests:** aggregation reconciliation, idempotency, time zones, tenant/branch isolation, exports (scope,
   permissions, plan, formula injection, queueing), feedback (safety, moderation, consent), platform authorization,
   job heartbeat, real-MySQL concurrency; Swahili coverage of catalogues.
7. **Docs:** ADR-0021, reference docs, admin guide, phase records, screenshots; Phase 12 prerequisites.

## Out of scope
Revenue reporting (no POS data), per-restaurant e-mail templates, ticket attachments, impersonation, public reviews
inside MezaPlus, backups and their monitoring (Phase 12), production deployment.

## Risks
- Figures are only as fresh as the last job run; the hourly job and the health page show staleness.
- Unique visitors older than 90 days can only be shown as visitor-days (sessions are deleted after 90 days).
- Large exports and reply e-mails depend on the queue worker.
- XLSX needs the PHP zip extension on the host; without it the Excel option is refused with a clear message.
