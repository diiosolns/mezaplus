# Data retention

What MezaPlus keeps and for how long. The legal basis and the final periods need the owner's review against the
Tanzania Personal Data Protection Act 2022 (docs/pilot/blockers.md); nothing here certifies compliance.

| Data | Kept | Removed by | Source |
|---|---|---|---|
| Visitor sessions (anonymous portal visitors) and their engagement links | 90 days | `CleanupExpiredVisitorSessionsJob`, daily 03:10 | ADR-0017 |
| Customer sign-in codes (hashed) | until 24 hours after expiry | `CleanupExpiredVerificationCodesJob`, hourly | ADR-0019 |
| Customer accounts without activity | 24 months (`CUSTOMER_RETENTION_MONTHS`), then erased (contacts removed, history anonymised) | `EraseInactiveCustomersJob`, daily 03:40 | ADR-0019 |
| Customer account on request | erased at once (*My account → Delete*, or staff erasure) | `CustomerPrivacyService` | ADR-0019 |
| Notification log entries (who was sent what, masked) | 90 days | `CleanupExpiredVerificationCodesJob`, hourly | ADR-0019 |
| Feedback comments | 24 months, then only the rating remains | `ApplyFeedbackRetentionJob`, daily 04:30 | ADR-0021 |
| Report export files | 24 hours | `CleanupReportExportsJob`, hourly | ADR-0021 |
| Staff sessions | 120 minutes idle (`SESSION_LIFETIME`) | Laravel session cleanup | configuration.md |
| Log files | 14 days (`LOG_DAILY_DAYS`), redacted | daily log rotation | ADR-0022 |
| Backups on the server | 14 days, at least the newest 3 | `DatabaseBackupJob` | ADR-0022 |
| Off-site monthly backups | 12 months (owner's copies) | the owner | backups.md |
| Audit log (`activity_logs`) | **no limit yet** | — | open decision |
| Failed jobs | until retried or deleted on the health page | platform staff | ADR-0021 |
| Loyalty ledger, vouchers, invoices and payments | no limit (financial and loyalty records) | — | ADR-0014/0018/0020 |
| Restaurant data after the restaurant is archived | kept (archived restaurants cannot sign in) | — | ADR-0012; deletion on request is a manual, owner-approved task |

Backups contain personal data for up to 14 days (server) or 12 months (off-site) after it was erased in the
application. Say so in the privacy notice once the owner has reviewed it.
