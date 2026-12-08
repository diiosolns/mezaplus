# Phase 09 handover

- **Base:** `main` @ `029eb29` (Phase 08 merged)
- **Branch:** `phase/09-customers` (head SHA reported at Gate A and in the PR)
- **Status:** ready for review, not pushed, not merged.

## Completed
- **Customer accounts without passwords:** sign-in and registration with a one-time email code (SMS adapter in place,
  switched off until a provider is approved). Codes are 6 digits, stored only as an HMAC, valid 10 minutes, single use,
  dead after 5 wrong tries, bound to the browser that asked, throttled per address and per IP. Every answer is generic,
  so nobody can learn whether an account exists.
- **Sessions:** a hashed token in an HttpOnly cookie scoped to `/r/{slug}`, bound to one restaurant, rotated on each
  sign-in, ended on sign-out, block and erasure, 30 days idle / 90 days total. Account forms use signed single-use
  tokens and an Origin check.
- **Identity:** phone (E.164) and email normalised, encrypted, and found by a per-restaurant HMAC blind index, so the
  same person at two restaurants is two unrelated customers.
- **Privacy:** separate versioned `service` and `marketing` consents (grant and withdrawal rows); profile (name,
  birthday month and day set once); data export (JSON) and account deletion by the customer; masked contacts for
  staff without `customers.manage`; erasure in place; retention job (24 months inactivity) and hourly code cleanup;
  audit of every action.
- **Visits:** staff record a visit from the customer's 6-character visit code (or exact phone/email) with receipt and
  amount, permission `visits.record`; one visit per receipt and branch, idempotent retries, reversal within 7 days.
  A voucher redemption by a verified customer records one visit. Scans and page views are never visits.
- **Offers:** verified audience, per-customer limit (locked per customer), welcome, returning, birthday and exclusive
  offers for verified customers with marketing consent; customer on vouchers, redemptions, scans and events;
  restricting `customer_id` foreign keys on 5 tables.

Details: implementation.md and ADR-0019.

## Dependencies introduced
None.

## Migration and rollback
**Upgrade** (docs/deployment.md, "Upgrading a Phase 08 installation to Phase 09"):
1. Back up the database and **back up `APP_KEY`**.
2. Configure a real SMTP mailer (`MAIL_MAILER=smtp`, host, port, user, password, from address) **before** announcing
   accounts. With the `log` or `array` mailer, email sign-in stays hidden.
3. Deploy; `php artisan migrate --force` — 3 additive migrations (6 tables, 5 foreign keys). The last one stops if any
   existing `customer_id` value has no customer (none should exist: nothing wrote them before Phase 09).
4. `php artisan db:seed --class=ProductionSeeder --force` to add `visits.record` to the roles.
5. `php artisan optimize`; confirm the scheduler cron runs (`customers:cleanup-verification-codes` hourly,
   `customers:erase-inactive` daily at 03:40).

**Rollback:**
- **Code:** redeploy the Phase 08 release. It ignores the new tables; signed-in customers simply become anonymous.
  The new foreign keys only refuse unknown customers, which Phase 08 never writes.
- **Schema:** only without real customer data, `php artisan migrate:rollback --step=3`. With real data, restore the
  backup.

## Local verification
```bash
git checkout phase/09-customers
composer install && npm ci && npm run build
php artisan migrate && php artisan db:seed --class=ProductionSeeder
DB_USERNAME=... DB_PASSWORD=... php vendor/bin/phpunit            # expect OK (588 tests)
php vendor/bin/phpunit tests/Feature/Customer                      # 30 tests, including real-MySQL concurrency
vendor/bin/pint --test
php artisan serve
```

To try it manually (a local SMTP catcher such as Mailpit with `MAIL_MAILER=smtp`, or any real SMTP account):
1. Open `/r/{slug}` on a phone or narrow browser, **Sign in**, enter an email, tick the privacy notice and optionally
   personal offers, open the email and type the code. *My account* opens.
2. **Campaigns → New campaign:** a *Welcome* offer (it becomes verified-only automatically), publish it. Back on the
   phone, the offer appears under "Just for you"; claim it.
3. In *My account*, note the visit code. In the workspace, **Visits**, type the code, a receipt number and an amount,
   **Record visit**. Record the same receipt again: "already recorded".
4. **Customers:** find the customer by exact email, open them, see the visit and the voucher; download the data.
5. On the phone, turn off personal offers: the welcome offer disappears; the voucher already claimed still works.
6. **Delete my account**: the customer is erased and signed out; staff see "Erased customer".

## Known issues and follow-ups
1. **No SMS provider.** Phone sign-in is off. Choosing one (for example a Tanzanian bulk-SMS aggregator) needs the
   owner's approval, a contract, sender-ID registration, a new `SmsGateway` implementation and credentials. Live
   messages need separate approval.
2. **SMTP is required** for any sign-in. Without it, verified and personal offers cannot be claimed.
3. **Codes are sent synchronously** (no queue worker on cPanel): a slow mail server slows the request. Moving to a
   queued send is possible once a worker exists.
4. **Visit honesty** depends on the cashier checking the receipt; visits are attributed, audited and reversible.
5. **`APP_KEY` rotation** makes every customer unfindable and every contact unreadable; a re-keying procedure is a
   Phase 12 item if ever needed.
6. **Exact search only:** staff cannot search by part of a phone or email (blind index).
7. **PDPA 2022** review of the privacy notice text before launch (legal, not code). The notice is versioned with
   `CUSTOMER_POLICY_VERSION`.
8. **Inherited:** no page Content-Security-Policy yet; trusted proxies to configure for production (rate limits use
   the client IP); owner MFA in Phase 12; merged remote branches `phase/01`–`phase/08` still to be deleted in the
   GitHub UI.

## Phase 10 (Points, visit stamps and rewards) prerequisites (not implemented)
SRS §06 (loyalty earning), §07.7 (loyalty tables), §08 (`loyalty.view`, `loyalty.configure`, `loyalty.award`, `loyalty.redeem` — the codes
already exist in the permission catalogue), §09.2 / §09.3 (`/r/{tenant}/loyalty` routes), §10 (loyalty services),
§13 (jobs). Roadmap gate: "Points, visit stamps and rewards".

- **Merge:** Phase 09 merged to `main`, CI green on MySQL 8.0 and MariaDB 10.11.
- **Builds on Phase 09:** loyalty belongs to a verified `customers` row; only **recorded, not reversed**
  `customer_visits` can earn stamps or points (scans and page views never do). Each visit is earned at most once (key
  the ledger entry by `customer_visit_id`), and reversing a visit must reverse what it earned.
- **Tables (additive):** a loyalty programme per restaurant (points per TZS and/or stamps per visit, reward
  thresholds, expiry), an append-only points/stamps ledger with `tenant_id` composite FKs to `customers` and
  `customer_visits`, rewards and reward redemptions. Money in DECIMAL(18,2); balances derived from the ledger or kept
  as a locked cached balance.
- **Concurrency:** earn, adjust and redeem lock the customer row (the Phase 09 lock order: customer → receipt visits),
  with idempotency keys; tests on real MySQL with a second connection.
- **Offers:** enable `OfferType::Loyalty` (still refused by `isEnabled()`), loyalty QR codes, and decide whether a
  voucher redemption earns points (never twice on replay or reversal).
- **Customer pages:** `/r/{slug}/loyalty` (balance, stamps, rewards) linked from *My account* (`customer.account`);
  include loyalty data in the JSON export and in erasure.
- **Staff:** loyalty settings (`loyalty.configure`), awarding and manual adjustments with reason and audit (`loyalty.award`), reward redemption (`loyalty.redeem`),
  balances on the customer page (`loyalty.view`).
- **Owner decisions needed:** points vs stamps vs both; earning rate and rounding; expiry of points; whether staff
  adjustments need a second approver; whether rewards are vouchers (reuse `coupons`) or a separate redemption; plan
  feature flag for loyalty.

## Pending integration tests (Phase 10)
| Test |
|---|
| A recorded visit earns stamps/points exactly once, including on an idempotent replay; a reversed visit reverses them. |
| Two concurrent reward redemptions by one customer cannot overspend the balance (real MySQL). |
| A loyalty offer (`offer_type = loyalty`) and loyalty QR codes work only for verified customers of that restaurant. |
| A voucher redemption earns or does not earn points according to the programme, never twice. |
| Export contains and erasure empties loyalty data; another restaurant cannot see balances. |
