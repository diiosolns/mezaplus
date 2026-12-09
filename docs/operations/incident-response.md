# Incident response

For the pilot period. Keep it short and written down: every incident gets an entry in the operations log (date,
time EAT, what happened, who acted, what changed, follow-up).

## Roles
- **Incident lead:** the platform owner (or the person they name). Decides on maintenance mode, restore and
  messages to restaurants.
- **Technical contact:** whoever holds SSH/cPanel access.
- **Restaurant contact:** the owner of each pilot restaurant (phone numbers in the pilot sheet, not in this repo).

## Severity
| Level | Examples | Response |
|---|---|---|
| 1 Critical | site down; data of one restaurant visible to another; leaked credentials or `APP_KEY`; data loss | start within 1 hour, maintenance mode if needed, tell affected restaurants the same day |
| 2 High | sign-in broken; vouchers or loyalty cannot be redeemed; backups failing 2 nights in a row | same working day |
| 3 Normal | one page broken; a report wrong; a translation missing | next release |

## First steps (any level)
1. Write down the time and what was seen (screenshots without customer data).
2. Check **/platform/health** and the newest log file (`storage/logs/`).
3. If data may be exposed or damaged: `php artisan down --retry=60` and take a backup (`php artisan backup:run`).
4. Do not delete logs, backups or audit entries; they are the evidence.

## Playbooks
**Site down / error 500.** Read the newest log entry. Common causes: `.env` changed without `php artisan config:cache`;
missing PHP extension after a host change; full disk (cPanel → *Disk Usage*; delete old release folders, not
backups). If a new release caused it, roll back (deployment.md → *Rollback*).

**Suspected cross-restaurant data exposure.** Level 1. Maintenance mode, keep evidence (log lines with request ids,
audit entries), identify the route and restaurants, fix and add a test before going live again. The Tanzania PDPA
may require notifying the regulator and the people affected: the owner decides with legal advice (blockers.md).

**Leaked password or account takeover.** Suspend the user (platform *Users*, or the restaurant's *Employees*), reset
their password via *Forgot password*, reset two-step sign-in if needed, review the audit log for their actions.

**Lost two-step device.**
- A restaurant user: they can use a recovery code; otherwise the restaurant owner turns it off for themselves only;
  staff ask a platform administrator to reset it on **/platform/users/{user}** (reason required, audited).
- A platform user: another platform owner resets it on the users page after checking identity by phone or in person.
- The **only** platform owner: on the server, after identity is checked offline:
  `php artisan mezaplus:two-factor:reset owner@example.com --reason="Lost phone, identity checked by …"`. The reset is
  audited as a system action; the owner sets it up again at the next sign-in.

**Leaked `APP_KEY` or database password.** Change the database password in cPanel and `.env` at once, then
`php artisan config:cache`. **Do not rotate `APP_KEY` without a plan**: it would make customer contacts, vouchers,
two-step secrets and recovery codes unreadable. Ask for a reviewed key-rotation change (re-encryption) instead.

**Backups failing.** Run `php artisan backup:run` by hand and read the error (disk full, `mysqldump` missing → set
`BACKUP_METHOD=php`, database permissions). Until fixed, use cPanel → *Backup* daily.

**Queue stuck / tasks overdue.** Check the cron entry (`* * * * * cd …/current && php artisan schedule:run`), run it by
hand, look for a failing job on the health page. Vouchers, loyalty and limits are still checked in the request.

**Restore needed.** docs/operations/backups.md → *Restore after data loss*.

## After the incident
Within 5 working days: what happened, impact (restaurants, customers, period), cause, fix, and what prevents it next
time. Share a short version with the affected restaurants.
