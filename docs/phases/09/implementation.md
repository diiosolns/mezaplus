# Phase 09 implementation

Decisions: [ADR-0019](../../decisions/ADR-0019-customer-identity-verification-and-visits.md). Base `029eb29`.

## Dependencies
None added, upgraded or downgraded. `composer.json`, `composer.lock`, `package.json` and `package-lock.json` are
unchanged (`git diff 029eb29` on them is empty).

## Schema (3 additive migrations, `2026_12_13_100100`–`100300`)
| Migration | Changes |
|---|---|
| 100100 | `customers` (unique `(tenant_id, phone_hash)`, `(tenant_id, email_hash)`, `(tenant_id, visit_code_hash)`, CHECK `customers_state_chk`), `customer_consents` (generated `active_type`, unique `(customer_id, active_type)`, CHECK), `customer_visits` (generated `active_receipt_key`, unique `(tenant_id, branch_id, active_receipt_key)`, `(tenant_id, idempotency_key)`, `coupon_redemption_id`; CHECK) |
| 100200 | `customer_verification_challenges`, `customer_sessions` (unique `token_hash`), `notification_logs` (CHECK sent ⇔ `sent_at`) |
| 100300 | orphan check, then `{visitor_sessions,qr_scan_events,engagement_events,coupons,coupon_redemptions}_customer_fk (tenant_id, customer_id)` → `customers`, restrict |

Details: [docs/database/schema.md](../../database/schema.md).

## Code
- **Enums** `app/Enums/Customer` (`CustomerStatus`, `ConsentType`, `VerificationChannel`, `CustomerVisitStatus`,
  `VisitSource`), `app/Enums/Notification/NotificationStatus`. Changed: `CampaignAudience::Verified` enabled;
  `OfferType` enables welcome, returning, birthday, exclusive (`isPersonal()`, `isOncePerCustomer()`), loyalty stays
  disabled.
- **Models** `app/Models/Customer/*`, `app/Models/Notification/NotificationLog`; exception `CustomerRejected`; DTOs
  `IssuedChallenge`, `VerifiedCustomer`, `VisitResult`; event `CustomerVisitRecorded`.
- **Support:** `ContactIdentity` (E.164 / lower-case email, HMAC blind index), `ContactMask`, `Receipt` (shared with
  `CouponRedemptionService`).
- **Services** `app/Services/Customer`: `CustomerVerificationService` (request/confirm), `CustomerSessionService`,
  `CustomerService`, `CustomerPrivacyService`, `CustomerVisitService`, `PortalFormToken`;
  `app/Services/Notification/VerificationCodeSender` and `Sms/DisabledSmsGateway` behind
  `Contracts/Notifications/SmsGateway` (bound from `CUSTOMER_SMS_DRIVER`); `VerificationCodeNotification` (mail, not
  queued).
- **Campaign integration:** `CampaignInput` (`per_customer_limit`, audience forced to verified for personal types or
  a limit), `CampaignService` (saves the limit; personal offers must be verified), `CampaignEligibilityService`
  (`identity()`, per-customer limit, birthday window), `CampaignSelectionService` (personal offers per customer),
  `CouponIssuanceService` (lock order campaign → limits → customer; `customer_id`; `forCustomer()`),
  `CouponRedemptionService` (customer on redemptions; visit through `recordForRedemption()`), `ScanTrackingService`
  and `RecordCouponEngagement` (customer on scans and events), `CampaignBuilder` (audience and per-customer fields).
- **HTTP:** middleware `ResolveCustomerSession` (`customer.session`); `Customer\AccountController`;
  `OfferController` (signed-in customers, customer vouchers); `Tenant\Customer\CustomerController`,
  `VisitController`; `CustomerPolicy`; Livewire `CustomerTable`, `VisitRecorder`; rate limiters
  `customer-verify-request`, `customer-verify-confirm`, `customer-account`.
- **Access:** `PermissionCatalog` adds `visits.record` (branch manager, cashier; owner and manager through "all").
  `AuditService::record()` accepts `actorId` for customer actors.
- **Jobs** (`routes/console.php`): `CleanupExpiredVerificationCodesJob` hourly, `EraseInactiveCustomersJob` daily 03:40.
- **Views:** `customer/account*.blade.php`, `customer/_privacy.blade.php`, updated offer, offer card, vouchers and
  portal layout; `tenant/customers/*`, `tenant/visits/*`, two Livewire views; campaign builder and campaign page.
- **Config:** `config/customers.php`; navigation **Visits** and **Customers**; 167 Swahili strings.

## Tests changed from Phase 08
- `OfferPortalTest`: verified audiences are now enabled (the Phase 08 assertion that they were disabled is replaced).
- `CampaignManagementTest`: welcome/returning/birthday/exclusive and verified audiences publish; only loyalty is
  still refused.
- `TenancySchemaTest`: 48 tenant permission codes (was 47).
- `SecurityBoundaryTest`: the customer route list, limiters on every POST, `customer.session` on `/r/` routes.

## Deviations
Recorded in ADR-0019 ("Deviations from the SRS"): blind-index and encrypted contact columns, birthday without year,
extra visit and challenge columns, the new `customer_sessions` table, no `notification_templates`, the account route
at `/r/{slug}/account`, and the new `visits.record` permission.
