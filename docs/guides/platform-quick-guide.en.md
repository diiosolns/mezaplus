# MezaPlus quick guide for platform administrators

For the MezaPlus team (platform owner, administrators, support) during the pilot. Details: [admin-guide.md](admin-guide.md)
and [docs/operations](../operations/). Kiswahili: [platform-quick-guide.sw.md](platform-quick-guide.sw.md).

## Every sign-in
- Two-step sign-in is **required** for platform accounts. At the first sign-in you are taken to **Security**: scan the
  QR code with an authenticator app, enter the code, **Turn on**, and store the 10 recovery codes offline.
- Use **Platform administration** from the account menu. Platform roles give no access to a restaurant's workspace.

## Daily (10 minutes, owner or a named administrator)
1. **Health**: no task *Overdue*, no failed job, the newest backup from last night, errors in the last 24 hours
   explained.
2. **Restaurants**: approve new pilot restaurants (only the agreed 3–5), check none is unexpectedly suspended.
3. **Support**: answer open tickets the same working day. Opening a ticket is recorded in that restaurant's audit log.
4. **Subscriptions → Payments**: confirm or reject payment notices (pilot payments are recorded by hand; no gateway).

## Weekly
- Monday: the Sunday restore check passed (**Health → Scheduled tasks → backups:verify**).
- **Audit log**: skim platform actions (roles granted, resets, failed-job retries).
- `php artisan loyalty:reconcile` over SSH: exit 0.

## Monthly
- Download the newest backup folder to the owner's encrypted storage; note it in the operations log
  ([backups.md](../operations/backups.md)).
- Review who has platform roles (**Users**); remove people who left.

## Common tasks
| Task | Where |
|---|---|
| A user lost their phone | **Users → (user) → Reset two-step sign-in** after checking identity by phone or in person; reason required |
| Suspend a user or restaurant | **Users → (user)** / **Restaurants → (restaurant) → Change status**, with a reason |
| Tell all restaurants something | **Announcements → New announcement → Publish** |
| Change prices or plan features | **Plans** (prices are SRS proposals until the owner confirms them) |
| Change the public phone/e-mail | **Settings** |
| A job failed | **Health → Failed jobs**: read, fix the cause, **Retry** or **Delete** (audited) |

## Never
- Never sign in with a restaurant user's password, ask for it, or share your own.
- Never run `migrate:fresh`, `migrate:reset`, `db:wipe` or `key:generate` on the live server.
- Never send customer data by e-mail or chat; use the restaurant's own export.
- No live payment charges and no SMS provider until the owner approves them (docs/pilot/blockers.md).

Incidents: [incident-response.md](../operations/incident-response.md).
