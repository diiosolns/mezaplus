# Monitoring and logs

No external monitoring service is used (ADR-0022 §3). Everything below is on **/platform/health** (permission
`platform.health.view`) or in the log files.

| What | Where | Normal | Act when |
|---|---|---|---|
| Scheduled tasks (heartbeat) | Health → *Scheduled tasks* | each task has a recent *Last success* | a task shows **Overdue**: the cron entry is missing or failing; run `php artisan schedule:run` by hand and read the output |
| Queue | Health → *Queue* | 0–few waiting jobs, oldest under a few minutes | many jobs waiting or old: the worker is not running (`QUEUE_WORKER_FROM_SCHEDULER`, cron) |
| Failed jobs | Health → *Failed jobs* | none | read the error, fix the cause, then *Retry* (or *Delete*); both are audited |
| Backups | Health → *Backups* | newest from last night | older than 26 hours, or a failure |
| Errors | Health → *Latest errors* (last 24 hours, newest 5) | 0 | any new error: open the log file for the full entry |
| Uptime | an external free check of `https://your-domain/up` (optional, owner's choice) | 200 | not 200 for 5 minutes |

## Log files
- `storage/logs/laravel-YYYY-MM-DD.log`, one per day, kept 14 days (`LOG_DAILY_DAYS`); level `info` in production.
- Before a line is written, e-mail addresses, phone numbers, tokens, passwords, codes and secrets are replaced by
  `[email]`, `[phone]` or `[redacted]` (`App\Support\Logging\RedactSensitiveData`). Exceptions are written as
  redacted text. Lines written before Phase 12 are not rewritten; they age out after 14 days.
- Each request has a request id (`request_id` in log lines and audit entries) to follow one action.
- Content-Security-Policy reports arrive at `/csp-report` and are logged as warnings `csp.violation`. A burst after a
  release means a page needs a fix; with `MEZAPLUS_CSP_STAFF_MODE=report` staff pages only report.

## Weekly (15 minutes)
1. Health page: no overdue task, no failed job, backups fine, restore check passed on Sunday.
2. Skim the warnings in the last 7 log files: `grep -h "\.WARNING\|\.ERROR" storage/logs/laravel-*.log | cut -c1-200 | sort | uniq -c | sort -rn | head`.
3. cPanel → *Disk Usage*: backups and logs under the plan's limit.
4. `php artisan loyalty:reconcile` (exit 0).
