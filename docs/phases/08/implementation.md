# Phase 08 implementation

Decisions: [ADR-0018](../../decisions/ADR-0018-promotional-campaigns-coupons-and-redemption.md). Base `0a04eb4`.

## Dependencies
None added, upgraded or downgraded. `composer.json`, `composer.lock`, `package.json` and `package-lock.json` are
unchanged.

## Schema (3 additive migrations, `2026_12_12_100100`–`100300`)
| Migration | Changes |
|---|---|
| 100100 | `campaigns` (CHECK `campaigns_values_chk`), `campaign_rewards` (`campaign_rewards_values_chk`), `campaign_rules` (`campaign_rules_allowlist_chk`), `campaign_branches`, `campaign_menu_items`, `campaign_categories`, `campaign_schedules` (`campaign_schedules_window_chk`), `campaign_limits` (`campaign_limits_counts_chk`) |
| 100200 | `coupons` (unique `(tenant_id, code_hash)`, `coupons_status_chk`), `coupon_redemptions` (unique `coupon_id` and `(tenant_id, idempotency_key)`, receipt index, `coupon_redemptions_amounts_chk`), `coupon_redemption_reversals` (unique `redemption_id`) |
| 100300 | FK `qr_codes_campaign_fk (tenant_id, campaign_id)` → `campaigns`, restrict |

Details: [docs/database/schema.md](../../database/schema.md).

## Code
- **Enums** `app/Enums/Campaign`: `CampaignStatus` (counted statuses, labels, badges), `OfferType` (enabled types,
  hints), `RewardType`, `CampaignAudience`, `RuleType`, `CouponStatus`. Extended: `EngagementEventType` (`offer_view`,
  `coupon_claim`, `coupon_redeem`), `MediaPurpose::CampaignBanner`, `QrCodeType::Campaign` enabled ("Offer").
- **Models** `app/Models/Campaign`: `Campaign`, `CampaignReward`, `CampaignRule`, `CampaignSchedule`,
  `CampaignLimit`, `Coupon`, `CouponRedemption`, `CouponRedemptionReversal`; `QrCode::campaign()`.
- **Exceptions/DTOs:** `CampaignRuleViolation`, `CouponRejected(reason, message, field)`; `Eligibility`,
  `IssuedVoucher`, `CouponCheck`, `RedemptionResult`.
- **Services** `app/Services/Campaign`:
  - `CampaignInput` — validates and normalises builder input; `lockedSettings()` for the after-first-voucher lock.
  - `CampaignService` — `create`, `update`, `publish` (reserves `campaigns.limit`), `pause`, `resume`, `end`,
    `archive`, `setBanner`, `removeBanner`, `processSchedules`, `problems()`; audit `campaign.*`.
  - `CampaignEligibilityService::evaluate()` (claim or redeem purpose), `CampaignSelectionService` (60 s cache).
  - `CouponIssuanceService::claim()` (campaign → limits locks, retry on a code collision), `forHolder()`,
    `revealCode()`; `VoucherCode`; `ClaimToken`.
  - `CouponRedemptionService::validate()`, `redeem()` (replay, 3 transaction attempts, locks campaign → limits →
    coupon, receipt stacking check `FOR UPDATE`), `reverse()`; `DiscountCalculator`; `ReviewWording`.
  - `app/Support/Campaign/OfferText` — reward, conditions, schedule and validity texts (EN/SW).
- **Events/listeners/jobs:** `CampaignPublished`, `CouponClaimed`, `CouponRedeemed` (`ShouldDispatchAfterCommit`);
  `RefreshCampaignCache`, `RecordCouponEngagement` (never throws); `ProcessCampaignSchedulesJob`
  (`campaigns:process-schedules`, every minute), `ExpireCouponsJob` (`campaigns:expire-coupons`, every 5 minutes).
- **Controllers:** `Customer\OfferController` (offers, offer, claim, voucher, vouchers),
  `Tenant\Campaign\CampaignController`, `Tenant\Campaign\CouponController` (Vouchers screen, JSON validate/redeem,
  reverse).
- **Livewire:** `Tenant\Campaign\CampaignBuilder` (create and edit, schedule windows, item search, locked fields),
  `Tenant\Campaign\CouponValidator` (check → redeem with an idempotency key per check, per-user rate limit).
- **Policy:** `CampaignPolicy` (permission + all-branch scope for changes).
- **Routes:** `routes/tenant.php` (campaigns in `subscription.active` + `feature:campaigns.enabled`; vouchers in
  `tenant.active` only), `routes/customer.php` (offers, claim, voucher pages); rate limiters `offer-claim`,
  `coupon-check`.
- **Views:** `tenant/campaigns/{index,show,form}`, `tenant/coupons/index`, `livewire/tenant/campaign/*`,
  `customer/{offers,offer,_offer-card,voucher,vouchers}`; offers banner in `layouts/portal`.
- **Config:** `config/campaigns.php`; `config/media.php` `campaign_banner`; navigation **Campaigns**
  (`campaigns.view`, feature `campaigns.enabled`) and **Vouchers** (`coupons.view`); 249 Swahili strings.

## Changes to existing code
- `FeatureAccessService` registers the `campaigns.limit` counter (scheduled, active and paused campaigns).
- `AppServiceProvider`: `CampaignPolicy`, rate limiters `offer-claim` and `coupon-check`.
- `BranchService::delete()` refuses branches used by campaigns, vouchers or redemptions; `MenuItemService::delete()`
  refuses the free item of an offer.
- `QRCodeService`: campaign destination (a campaign of this restaurant that has not ended), `campaign_id` saved;
  `QRCodeGenerator` offers a campaign list; the QR list shows the offer name.
- `QrScanController`: offer codes redirect to the live offer, otherwise to the menu.
- `ScanTrackingService::currentVisitorId()`; `PortalController` helpers made `protected`, `offerCount` for the banner,
  and a `whileHidden` flag so voucher pages stay reachable under a restricted plan.
- `PublicMediaController`: campaign banners are public while the campaign is scheduled or active.
- Tests changed deliberately: `SecurityBoundaryTest` (11 customer routes, only the claim is POST, throttled);
  `QrCodeManagementTest` (a campaign code without an offer is now refused on field `campaign`); `QrExportTest`
  renders the branch sheet at 300 dpi (an intermittent decode failure at 150 dpi, seen once in a full run).

## Defects found during this phase and fixed before review
- `firstOrNew([...])` on `CampaignReward` and `CampaignLimit` triggered mass assignment; replaced by
  `where()->first() ?? new` with `forceFill`.
- The builder's category list joined `menus` with an unqualified `status` column (ambiguous on MySQL/MariaDB); found
  by `CampaignManagementTest`.
- Voucher pages returned 503 while a restricted subscription hid the menu, although issued vouchers must stay
  redeemable (ADR-0018 §13); found by `OfferPortalTest`, fixed with `PortalController::page(..., whileHidden: true)`.
- The first SRS route sketch used one generic transition route; replaced by the SRS names `pause`, `resume`, `end`,
  `archive`.
