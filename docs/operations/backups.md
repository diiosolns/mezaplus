# Backups and restore

Applies from Phase 12 (ADR-0022 §2). Owner: the platform owner, or someone they name in writing.

## What is backed up
| Item | Where | How often | Kept |
|---|---|---|---|
| Database (all tables; `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches` without rows) | `storage/backups/{YYYYmmdd-HHMMSS}/database.sql.gz` | daily 01:40 (server time) | 14 days, never fewer than the newest 3 |
| Restaurant images (`storage/app/private/tenants/*/media`) | same folder, `media.zip` | daily | same |
| Checksums and counts | same folder, `manifest.json` | daily | same |
| `APP_KEY` and the production `.env` | **not on the server**: password manager of the platform owner | when created or changed | always |
| Code | GitHub (`main`) and the release folders | each release | the last 2 release folders |

Report exports (deleted after 24 hours) and log files are not backed up. Files are created with mode 0600 inside
`storage/`, which is not reachable from the web (the document root is `public/`).

## Daily checks (5 minutes, platform owner)
- **/platform/health → Backups**: "Newest" is from last night. A red warning appears when the newest backup is older
  than 26 hours; a failed run shows as *Failed* on the `backups:daily` row under *Scheduled tasks*. Then run `php artisan backup:run` over SSH and read the error.
- On Mondays, the same card shows that the Sunday restore check ran (task `backups:verify` in *Scheduled tasks*).

## Off-site copies
The backup folder is on the same server as the site, so it does not protect against losing the account.
- Keep the host's own backups switched on (cPanel → *Backup*; ask the host how long they keep them).
- **Monthly, first working day:** download the newest folder from `storage/backups/` (cPanel → *File Manager* →
  compress → download, or `scp`) to an encrypted disk or a private cloud folder only the owner can open. Keep 12.
- Write down each download in the operations log (date, folder name, where it is stored).

## Commands
```bash
php artisan backup:run                 # take a backup now (e.g. before migrating); exit 0 = done
php artisan backup:list                # list backups with method, tables, rows, size
php artisan backup:verify              # restore the newest backup into BACKUP_VERIFY_DATABASE and compare
php artisan backup:verify 20261209-065446   # a named backup
```
`backup:verify` needs a separate, empty database (`BACKUP_VERIFY_DATABASE`) that the application user may write to.
It drops and recreates every table **in that database only**; it refuses to use the live database.

## Restore after data loss (production)
Only the platform owner decides to restore. Restoring loses everything written after the backup.
1. `php artisan down --retry=60`.
2. Take a fresh backup of the current state anyway (`php artisan backup:run`), in case the restore must be undone.
3. Pick the backup (`php artisan backup:list`) and check it: `php artisan backup:verify NAME` (exit 0).
4. Restore the database: cPanel → *phpMyAdmin* → empty the database (drop all tables) → *Import*
   `database.sql.gz`; or over SSH:
   ```bash
   gunzip -c storage/backups/NAME/database.sql.gz | mysql -u DBUSER -p DBNAME
   ```
5. Restore images if they were lost: `cd storage/app/private && unzip -o ../../backups/NAME/media.zip`.
6. The `.env` must hold the **same `APP_KEY`** as when the backup was taken, otherwise customer contacts, vouchers
   and two-step sign-in cannot be read.
7. `php artisan migrate --force` (only if the code is newer than the backup), `php artisan optimize`,
   `php artisan up`.
8. Sign in, open a restaurant's menu, check **/platform/health**; run `php artisan loyalty:reconcile` (exit 0 means
   every loyalty balance matches its ledger).
9. Tell the affected restaurants what period was lost (docs/operations/incident-response.md).

## Evidence so far
- Tests: `BackupTest` (8 tests) restores a real mysqldump and a PHP export into the verify database on MySQL 8.0
  and MariaDB 10.11 in CI.
- Staging rehearsal 2026-12-09: `backup:run` and `backup:verify` on the production-mode install (100 tables), and a
  full rollback by restoring the pre-upgrade dump (`docs/phases/12/evidence/staging-rehearsal.txt`).
- Not yet: a restore on the real cPanel account. Do it once during the approved deployment, before the pilot starts.
