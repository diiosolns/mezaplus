<?php

/*
| Backups (SRS §12 Reliability, §13 DatabaseBackupJob; ADR-0022 §2).
|
| A backup is a folder under `path` holding database.sql.gz, media.zip (or media.tar.gz) and
| manifest.json (row counts and SHA-256 checksums). Backups hold customer data: the folder is
| outside the web root and never served. Copy them off the server (see docs/operations/backups.md).
| Customer contacts inside are encrypted with APP_KEY: keep a copy of APP_KEY separately,
| never next to the backups.
*/
return [
    'path' => env('BACKUP_PATH', storage_path('backups')),

    // auto: mysqldump when the host allows it (proc_open and the binary), otherwise the
    // built-in PHP export. php: always the built-in export. mysqldump: refuse without it.
    'method' => env('BACKUP_METHOD', 'auto'),
    'mysqldump_path' => env('BACKUP_MYSQLDUMP_PATH', 'mysqldump'),

    // Daily backups kept for this many days; the newest `keep_min` are never deleted.
    'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
    'keep_min' => (int) env('BACKUP_KEEP_MIN', 3),

    // Tables saved without their rows (temporary data that must not be restored).
    'structure_only' => ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches'],

    // Row counts of these may change while mysqldump runs; the restore check reports them
    // without failing. With the PHP export every count is exact.
    'volatile' => ['failed_jobs', 'scheduled_task_runs', 'activity_logs', 'notification_logs', 'engagement_events',
        'qr_scan_events', 'visitor_sessions', 'analytics_daily', 'customer_verification_challenges', 'customer_sessions'],

    // The restore check (backup:verify) restores the newest backup into this database on the
    // same server, compares it, then empties it. It must be a separate, empty database
    // created for this purpose; leave empty to skip the check.
    'verify_database' => env('BACKUP_VERIFY_DATABASE'),

    // The health screen warns when the newest backup is older than this.
    'stale_after_hours' => 26,
];
