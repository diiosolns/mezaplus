# Phase 08 plan: Promotional campaigns, coupons and redemption

- **SRS:** §05 (campaign module: offer types, rules, claim and redemption, fraud controls), §07.6 (campaign and coupon
  tables), §08 (`campaigns.*`, `coupons.*`), §09.2 and §09.3 (workspace and customer routes), §10 (campaign and
  coupon services, events, jobs), §11 (CampaignBuilder, CouponValidator), §12 (security), §13 (scheduled jobs).
- **Base:** `main` @ `0a04eb4` (Phase 07 merged, PR #7).
- **Branch:** `phase/08-campaigns`.
- **Decisions:** the owner approved all 19 recommendations on 2026-12-08. They are recorded in
  [ADR-0018](../../decisions/ADR-0018-promotional-campaigns-coupons-and-redemption.md).
- **Roadmap gate (SRS §15):** "Rules, claims, redemption; full lifecycle works."

## Scope
1. **Schema (additive, 3 migrations):** `campaigns`, `campaign_rewards`, `campaign_rules`, `campaign_branches`,
   `campaign_menu_items`, `campaign_categories`, `campaign_schedules`, `campaign_limits`, `coupons`,
   `coupon_redemptions`, `coupon_redemption_reversals`; foreign key `qr_codes.campaign_id` → `campaigns`. Composite
   tenant keys, CHECK constraints for values, rules, windows, counters and amounts.
2. **Services:** `CampaignService` (lifecycle, locked settings, plan limit), `CampaignEligibilityService`,
   `CampaignSelectionService`, `CouponIssuanceService` (claim under locks), `CouponRedemptionService` (validate,
   redeem with idempotency, reverse), plus `CampaignInput`, `VoucherCode`, `ClaimToken`, `DiscountCalculator`,
   `ReviewWording`.
3. **Events and jobs:** `CampaignPublished`, `CouponClaimed`, `CouponRedeemed` after commit; `RefreshCampaignCache`,
   `RecordCouponEngagement`; `ProcessCampaignSchedulesJob` (every minute), `ExpireCouponsJob` (every 5 minutes).
4. **Staff UI:** Campaigns list and page, Livewire `CampaignBuilder`, banner upload; Vouchers screen with the
   Livewire `CouponValidator`, JSON validate/redeem endpoints, reversal; `CampaignPolicy`; offer QR codes.
5. **Customer portal:** offers list and page, claim (signed token, nonce cookie, Origin check, rate limit), private
   voucher page and "My vouchers"; offers banner on portal pages; offer QR redirect.
6. **Guards:** branches with offers or vouchers and items given away by offers cannot be deleted.
7. **Tests:** management, portal, redemption, real-MySQL concurrency; updated Phase 07 boundary and QR tests;
   Swahili coverage.
8. **Docs:** ADR-0018, reference docs, owner guide, phase records, screenshots; Phase 09 prerequisites.

## Out of scope
Verified customers, consent, visits and per-customer limits (Phase 09). Welcome, returning, birthday, exclusive and
loyalty offers (Phases 09–10). Random rewards (excluded). Campaign dashboards and exports (Phase 11). Sending SMS,
email or WhatsApp messages. Ordering and POS integration (SRS exclusion).

## Risks
- Fraud at the till depends on staff checking receipts; MezaPlus blocks double use, replay, wrong branch or time and
  over-quota, not a dishonest cashier (redemptions are attributed and audited).
- "One per person" cannot be guaranteed while customers are anonymous; the quota is the real limit.
- Rotating `APP_KEY` makes issued voucher codes unfindable.
- The phase is large (11 tables, 5 services, 2 Livewire components, a new POST on the session-less portal).
