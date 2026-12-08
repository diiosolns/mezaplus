# Phase 09 plan: Customer identity, verification and verified visits

- **SRS:** §06 (identity, consent, earning input), §07.7 (`customers`, `customer_consents`, `customer_visits`), §07.8
  (`customer_verification_challenges`, `notification_logs`), §09.2 and §09.3 (customer routes), §10
  (CustomerService, CustomerVerificationService), §11 (ResolveCustomerSession, CustomerTable), §12 (security and
  privacy), §13 (SMS provider, scheduled jobs).
- **Base:** `main` @ `029eb29` (Phase 08 merged).
- **Branch:** `phase/09-customers`.
- **Decisions:** the owner approved all 17 recommendations on 2026-12-08. They are recorded in
  [ADR-0019](../../decisions/ADR-0019-customer-identity-verification-and-visits.md).
- **Acceptance (phase prompt):** verified registration and login; OTP expiry, replay and rate limits; tenant session
  isolation; consent withdrawal; duplicate receipt rejection; restricted offers work; concurrent per-customer claims
  cannot bypass limits; provider and privacy decisions documented.

## Scope
1. **Schema (additive, 3 migrations):** `customers`, `customer_consents`, `customer_visits`,
   `customer_verification_challenges`, `customer_sessions`, `notification_logs`; restricting `customer_id` foreign
   keys on `visitor_sessions`, `qr_scan_events`, `engagement_events`, `coupons`, `coupon_redemptions` after an orphan
   check.
2. **Services:** `CustomerVerificationService`, `CustomerSessionService`, `CustomerService`, `CustomerPrivacyService`,
   `CustomerVisitService`, `PortalFormToken`, `VerificationCodeSender` with an `SmsGateway` adapter (disabled).
3. **Portal:** `customer.session` middleware; sign-in, code, *My account*, profile, consent, export, delete,
   sign-out; sign-in from verified offers; customer vouchers.
4. **Staff:** Customers (Livewire `CustomerTable`, customer page with masked contacts, edit, block, erase, export);
   Visits (Livewire `VisitRecorder`, reversal); permission `visits.record`.
5. **Offers:** verified audience, per-customer limit with customer lock, welcome/returning/birthday/exclusive
   eligibility; customer on vouchers, redemptions, scans and events; a redemption by a verified customer is a visit.
6. **Jobs:** cleanup of codes and notification logs; retention erasure.
7. **Tests:** verification, privacy, visits, verified offers, real-MySQL concurrency, contact identity; updated
   Phase 08 tests; Swahili coverage.
8. **Docs:** ADR-0019, reference docs, owner guide, phase records, screenshots; Phase 10 prerequisites.

## Out of scope
An SMS provider (needs separate owner approval), marketing messages, loyalty points, stamps and rewards (Phase 10),
customer analytics (Phase 11), customer feedback (Phase 11), production deployment.

## Risks
- Nobody can sign in without working SMTP (and SMS stays off): restricted offers then cannot be claimed.
- Visit honesty depends on the cashier checking the receipt; MezaPlus blocks reuse, replays and wrong branches.
- Rotating `APP_KEY` makes all customers unfindable and contacts unreadable.
- Synchronous email: a slow mail server slows the sign-in request.
