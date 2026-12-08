# ADR-0019: Customer identity, verification and verified visits

- Status: Accepted. The owner approved all 17 Phase 09 decisions on 2026-12-08.
- Scope: SRS §06 (customer module), §07.7 (`customers`, `customer_consents`, `customer_visits`), §07.8
  (notifications), §09.2 and §09.3 (workspace and customer routes), §10 (CustomerService,
  CustomerVerificationService), §11 (ResolveCustomerSession, CustomerTable), §12 (security and privacy), §13
  (hosting, SMS provider, scheduled jobs).

## Context

Phases 07–08 gave restaurants an anonymous portal, offers and vouchers. Fairness rules that need to know who a person
is (one voucher per customer, welcome, returning and birthday offers, offers for verified customers only) were left
disabled, and `customer_id` columns had no foreign key. Customers in Tanzania mostly use mobile numbers; email is
less common. No SMS provider has been chosen or paid for, and sending real messages needs the owner's separate
approval. The portal runs without a Laravel session or CSRF middleware (ADR-0017 §10), on cPanel hosting without
Redis or a queue worker.

## Decision

1. **Channels.** Customers verify a phone number (SMS) or an email address with a one-time code. The SMS channel is a
   configurable adapter (`App\Contracts\Notifications\SmsGateway`, driver `CUSTOMER_SMS_DRIVER`); only `none`
   (`DisabledSmsGateway`) exists, so phone sign-in is hidden. **No SMS provider is integrated**; adding one needs the
   owner's approval, a new implementation of the interface and its credentials in the environment. Email is offered
   only when a real mailer is configured: the `log` and `array` mailers are refused (`customers.channels.email.
   unsafe_mailers`) so a code is never written to a log file or faked. Tests use `Notification::fake()` and an SMS
   test double only inside tests. When no channel is available the portal says "Signing in is not available at this
   restaurant yet."
2. **Codes.** 6 digits from `random_int`, valid 10 minutes, at most 5 wrong tries (then the challenge is dead), works
   once. Only `HMAC-SHA256('customer-code|challenge public id|code', APP_KEY)` is stored. A new code for the same
   address invalidates the earlier open one. Throttles: one code per address per 60 s, 3 per address per 10 minutes,
   10 code requests and 20 confirmations per IP per hour (route limiters `customer-verify-request`,
   `customer-verify-confirm`). The challenge is bound to the browser that asked: the cookie `mezaplus_verify` holds
   the challenge id and a 40-character binding secret whose SHA-256 is stored; a code typed in another browser fails.
   Codes and addresses are never logged; the email and SMS text say "never share it".
3. **Generic answers.** Asking for a code gives the same answer and redirect whether or not an account exists, and
   for blocked customers (who get no code: the attempt is logged as `skipped`). Wrong, expired, replayed and
   foreign-restaurant codes all give "This code is not valid or has expired."
4. **Accounts without passwords.** Registration is the first successful verification: the customer row is created
   with the verified contact, the optional name, the required privacy-notice consent and the optional marketing
   consent, in one transaction (a concurrent duplicate is resolved by the unique key and one retry). Signing in again
   is the same flow.
5. **Sessions.** `customer_sessions` stores `sha256(token)` of a 64-character random token kept in the HttpOnly
   cookie `mezaplus_customer` (path `/r/{slug}`, SameSite=Lax, Secure on HTTPS). A session belongs to one restaurant:
   a token presented under another slug resolves to nobody and the cookie is removed. Sessions end after 30 days
   unused or 90 days in total, on sign-out, when the customer is blocked or erased. Each verification starts a new
   session and ends the browser's previous one (rotation). The `customer.session` middleware
   (`ResolveCustomerSession`) puts the customer on the request; nothing the client sends about identity is trusted.
   Every account form carries a signed, single-use, 30-minute token for its purpose bound to the nonce cookie
   `mezaplus_form` (`PortalFormToken`, the ADR-0018 §8 design), and POSTs need an `Origin` or `Referer` of this site
   (403 otherwise, 419 for bad tokens).
6. **Identity storage.** Phone numbers are normalised to E.164 (local `07…`/`06…` → `+255…`; Tanzanian numbers must
   be mobile `+255[67]xxxxxxxx`); emails are trimmed and lower-cased. Each is stored encrypted (`*_ciphertext`,
   Laravel encryption) with an HMAC blind index `HMAC('customer-contact|channel|tenant|value', APP_KEY)` that is
   unique per restaurant, so the same person at two restaurants is two unrelated customers. Only the birth month and
   day are kept (no year), set once by the customer (staff with `customers.manage` can correct it); a birthday counts
   for birthday offers only 30 days after it was saved (`birthday_set_at`).
7. **Consent.** `service` (the privacy notice, required for an account) and `marketing` (personal offers, optional)
   are separate rows with the policy version (`CUSTOMER_POLICY_VERSION`), the source and the time. Rows are never
   edited except to set `revoked_at`; granting again adds a row (one active row per type, enforced by a unique key on
   a generated column). Withdrawing marketing hides personal offers at once; vouchers already issued stay valid.
   Browsing the menu, anonymous offers and vouchers never need an account.
8. **Privacy rights and retention.** The customer can download their data as JSON and delete their account from
   *My account*; staff with `customers.export` can download it and `customers.manage` can erase it. Erasure empties
   the row in place (name, contacts, hashes, birthday, visit code), revokes consents, ends sessions, deletes
   challenges and unlinks visitor sessions; visits and vouchers stay as anonymous records because their foreign keys
   restrict. `EraseInactiveCustomersJob` (daily 03:40) erases customers with no activity for 24 months
   (`CUSTOMER_RETENTION_MONTHS`, 0 turns it off). `CleanupExpiredVerificationCodesJob` (hourly) deletes challenges
   after 24 hours and `notification_logs` after 90 days. All of it is audited.
9. **Foreign keys.** `customer_id` on `visitor_sessions`, `qr_scan_events`, `engagement_events`, `coupons` and
   `coupon_redemptions` now references `customers (tenant_id, id)` with `RESTRICT`; the migration first checks for
   orphan values and stops if it finds any (none existed). Customers are never deleted, only erased.
10. **Staff access.** `customers.view` (branch manager, marketing manager, analyst, manager, owner) sees the list and
    details with masked contacts (`+2557•••••678`, `a•••@example.com`); `customers.manage` (owner, manager) sees full
    contacts and can edit the name and birthday, block, unblock and erase; `customers.export` downloads the data. The
    customer list is restaurant-wide; visit lists show only the member's branches. Customer pages stay outside
    `subscription.active` so data rights work while restricted.
11. **Verified visits.** New permission `visits.record` (branch manager, cashier; manager and owner have every
    permission). The customer shows a 6-character visit code from *My account* (Crockford alphabet, valid 10
    minutes, stored as an HMAC, replaced each time it is shown); staff with `customers.view` may also find the
    customer by exact phone or email. Staff enter the receipt reference and the purchase amount. One recorded visit
    per receipt and branch (unique key on a generated column that is empty once reversed) and per idempotency key;
    retries replay the first result. `customers.manage` can reverse a visit within 7 days with a reason. A voucher
    redemption by a verified customer records the visit itself (once, linked to the redemption), unless the receipt
    already has one. **Scans and page views never count as visits.**
12. **Linking.** On verification the browser's visitor session is linked to the customer, so later scans and events
    carry the customer. Vouchers claimed before signing in stay anonymous (no retroactive linking).
13. **Per-customer limit.** `campaign_limits.per_customer_limit` (1–100) counts the customer's non-void vouchers of
    the offer on every phone and browser. Claims lock campaign → limits → customer, so two phones of one customer are
    serialised. Setting a limit makes the offer for verified customers only. Lock order for redemptions: campaign →
    limits → coupon → receipt redemptions → customer → receipt visits; for staff visits: customer → receipt visits.
14. **Offer types.** `welcome` (customers registered in the last 30 days, once), `returning` (at least one recorded
    visit), `birthday` (±7 days around the birthday in the restaurant timezone, once per birthday window; 29 February
    is the 28th in other years) and `exclusive` (any verified customer) are enabled. These four are *personal* offers:
    always for verified customers who allow personal offers (marketing consent), hidden from everyone else. A
    `standard`, `happy_hour` or `spending` offer can also be limited to verified customers (`audience = verified`);
    it is then shown to everyone with a "Sign in to claim" button and needs no marketing consent. `loyalty` stays disabled until Phase 10. Windows and
    days come from `config/customers.php`.
15. **Notifications.** Only `notification_logs` (channel, purpose, masked destination, status `sent`/`failed`/
    `skipped`, provider, error class) is created; message templates stay in code and the language files, so
    `notification_templates` is not created. Codes are sent synchronously (no queue worker on cPanel). A sending
    failure is logged with the exception class only and the customer sees the same generic answer.
16. **Plans and restriction.** Customer accounts are available on every plan (no new feature flag). While a
    subscription is restricted, signed-in customers can still open *My account*, download their data, change consent,
    delete their account and sign out; new sign-ins are refused because the portal is hidden.
17. **SRS deviations** (below).

## Deviations from the SRS (owner approved)
- `customers`: `phone_hash`, `phone_ciphertext`, `email_hash`, `email_ciphertext` instead of plain `phone`/`email`;
  `birth_month`, `birth_day`, `birthday_set_at` instead of `birthday`; added `public_id`, `visit_code_hash`,
  `visit_code_expires_at`, `last_seen_at`, `erased_at`.
- `customer_consents`: added `source` and the generated `active_type`.
- `customer_visits`: added `public_id`, `receipt_key`, `idempotency_key`, `source`, `coupon_redemption_id`,
  `reversed_at`, `reversed_by`, `reversal_reason` and the generated `active_receipt_key`.
- `customer_verification_challenges` (SRS §07.8): `destination_hash`, `destination_hint` and the encrypted
  `destination_ciphertext` instead of a plain `destination`; added `public_id`, `channel`, `binding_hash`,
  `invalidated_at`.
- New table `customer_sessions` (SRS §09.3 asks for authorised customer sessions without naming a table).
- `notification_templates` not created (§15 above); `notification_logs` has `tenant_id` nullable for platform mail.
- Routes: the SRS §09.3 `POST /r/{tenant}/customer/verify/request` and `/confirm` are kept as written. The customer
  account is `GET /r/{slug}/account` (`customer.account`) rather than `/r/{tenant}/loyalty/account`, because the
  account exists without loyalty; Phase 10 adds the loyalty pages under `/loyalty` and links them from it. Added
  `GET /customer/verify` (code form) and `POST /customer/profile`, `/consent`, `/delete`, `/logout`,
  `GET /customer/export` for the privacy rights. Workspace: `/visits` and the customer actions beside the SRS
  `customers.index`.
- New permission `visits.record` (not in the SRS §08 catalogue).
- No SMS provider integrated (§1): SMS sign-in is off until the owner approves one.

## Consequences
- Rotating `APP_KEY` makes existing contact hashes, codes and voucher codes unfindable and the ciphertexts unreadable;
  `APP_KEY` must be backed up and never rotated without a migration plan.
- Without a real mailer and without an approved SMS provider, nobody can sign in: verified and personal offers then
  cannot be claimed. Deployment must configure SMTP before announcing accounts.
- Visit counts are as honest as the cashier: MezaPlus blocks reuse of a receipt, replays and wrong branches, and
  attributes and audits every visit, but cannot see the till.
- Blind indexes allow exact lookups only; staff cannot search by part of a phone number or email.
- Phase 10 (points, visit stamps, rewards) builds on `customers` and `customer_visits`.
