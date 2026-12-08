# Phase 11 implementation

Decisions: [ADR-0021](../../decisions/ADR-0021-analytics-feedback-and-platform-operations.md). Base `6ed61cf`.

## Dependencies
None added, upgraded or downgraded. `composer.json`, `composer.lock`, `package.json` and `package-lock.json` are
unchanged (`git diff 6ed61cf` on them is empty). XLSX files use PHP's ZipArchive (the `zip` extension) when present.

## Schema (3 additive migrations, `2026_12_15_100100`–`100300`)
| Migration | Changes |
|---|---|
| 100100 | `analytics_daily` (generated `branch_key`, unique `(tenant_id, metric_date, metric_code, branch_key, dimension_key)`, composite branch FK), `report_exports` (CHECK status/format and "ready ⇒ file and completion time") |
| 100200 | `customer_feedback` (CHECK rating 1–5, status, hidden ⇔ `hidden_at`, reply e-mail only with a customer; unique `(tenant_id, dedupe_key)`), `feedback_responses` (composite FK to feedback), `review_links` (CHECK provider, status, `https://` URL) |
| 100300 | `platform_announcements` (+ `platform_announcement_dismissals`), `support_tickets`, `support_ticket_messages`, `notification_templates` (generated `tenant_key`, unique per channel/event/locale), `scheduled_task_runs` |

No existing table changed. Details: [docs/database/schema.md](../../database/schema.md).

## Code
- **Enums:** `ExportFormat`, `ExportStatus`, `FeedbackStatus`, `ReviewProvider`, `AnnouncementAudience`,
  `AnnouncementStatus`, `TicketPriority`, `TicketStatus`. Changed: `QrCodeType::Feedback` enabled;
  `EngagementEventType` `category_view`, `offer_impression`.
- **Models:** `AnalyticsDaily`, `ReportExport`, `CustomerFeedback`, `FeedbackResponse`, `ReviewLink`,
  `NotificationTemplate`, `PlatformAnnouncement`, `ScheduledTaskRun`, `SupportTicket`, `SupportTicketMessage`;
  exceptions `ReportRejected`, `FeedbackRejected`, `PlatformOperationRejected`; DTO `ReportFilters`.
- **Analytics:** `Support\Analytics\MetricCatalog`; `Services\Analytics\AnalyticsService` (aggregation),
  `ReportService`/`ReportSummary`/`ReportTables` (figures, comparison, staff activity, subscription history),
  `ExportService`; writers `Support\Export\CsvWriter`, `XlsxWriter`, `PdfTableWriter` (on the Phase 07
  `PdfDocument`, which gained text-table helpers); jobs `AggregateAnalyticsJob` (hourly :07),
  `GenerateDailyAnalyticsJob` (02:20), `GenerateReportExportJob`, `CleanupReportExportsJob` (hourly :37); command
  `analytics:rebuild {from} {to} {--tenant=}`.
- **Feedback:** `FeedbackService`, `ReviewLinkService`, `ApplyFeedbackRetentionJob` (04:30); `CustomerPrivacyService`
  empties comments on erasure and includes feedback in the export.
- **Operations:** `PlatformMetricsService`, `AnnouncementService`, `SupportTicketService`, `JobHealthService`,
  `ScheduledTaskMonitor` (queue events), `NotificationTemplateService`, `Support\Notification\NotificationEvents`,
  `Audit\AuditLogQuery`, `SendOperationalNotificationJob` + `OperationalMail` (queued after commit, consent and
  per-restaurant switch honoured, logged in `notification_logs`); `config/operations.php`.
- **Permissions:** 6 platform codes (`platform.analytics.view`, `platform.announcements.manage`,
  `platform.support.view`, `platform.support.manage`, `platform.health.view`, `platform.jobs.manage`) in
  `PermissionCatalog`; role sets per ADR-0021 §13. Total 19 platform + 48 tenant codes.
- **HTTP:** tenant `Analytics\ReportController`, `Feedback\FeedbackController`, `Feedback\ReviewLinkController`,
  `Support\SupportTicketController`, `AuditLogController`; platform `DashboardController` (figures),
  `AnnouncementController`, `SupportController`, `OperationsController` (analytics, audit, health, failed jobs),
  `NotificationTemplateController`, `TenantController` (audited view); portal `FeedbackController`, category beacon
  in `PortalController`, impressions in `OfferController`; Livewire `DashboardMetrics`, `AnalyticsDashboard`;
  rate limiters `portal-beacon`, `feedback`, `exports`, `support`.
- **Views:** `tenant/reports/*`, `tenant/feedback/*`, `tenant/support/*`, `audit/index`, `platform/analytics`,
  `platform/health`, `platform/announcements/*`, `platform/support/*`, `platform/settings/notifications`,
  `partials/announcements`, `customer/feedback`, `customer/feedback-thanks`; workspace dashboard tiles; feedback
  link in the portal; replies on the customer account page; navigation entries.
- **Translations:** about 400 Swahili strings, including the metric and notification catalogues (enforced by
  `TranslationCoverageTest`).

## Tests changed from Phase 10
- `SecurityBoundaryTest`: the category beacon and the three feedback routes with their limiters.
- `TenancySchemaTest`: the permission count (19 platform + 48 tenant codes).
- `BuildsCampaigns::setFeature` clears the feature cache.
- `TranslationCoverageTest`: new test for the metric and notification catalogues.

## Deviations
Recorded in ADR-0021 ("Deviations from the SRS"): extra tables `report_exports`, `scheduled_task_runs`,
`platform_announcement_dismissals`; extra columns; `activity_logs` kept as the audit table; retention anonymises
instead of deleting; extra routes.
