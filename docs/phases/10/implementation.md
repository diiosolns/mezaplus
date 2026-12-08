# Phase 10 implementation

Decisions: [ADR-0020](../../decisions/ADR-0020-loyalty-points-stamps-and-rewards.md). Base `96dccbf`.

## Dependencies
None added, upgraded or downgraded. `composer.json`, `composer.lock`, `package.json` and `package-lock.json` are
unchanged (`git diff 96dccbf` on them is empty).

## Schema (3 additive migrations, `2026_12_14_100100`–`100300`)
| Migration | Changes |
|---|---|
| 100100 | `loyalty_programs` (generated `live_marker`, unique `(tenant_id, live_marker)`, CHECK `loyalty_programs_chk`), `loyalty_program_branches` (unique `(program_id, branch_id)`), `loyalty_rewards` (FKs to `media_assets` and `menu_items`, CHECK `loyalty_rewards_chk`) |
| 100200 | `loyalty_accounts` (unique `(customer_id, program_id)`, membership number per restaurant, CHECK balances ≥ 0), `loyalty_transactions` (unique idempotency key per restaurant and `reverses_id`, CHECK sign per type and `balance_after ≥ 0`), `loyalty_point_lots` (unique earning transaction, CHECK remaining ≤ original and expired ⇒ 0), `loyalty_point_allocations` (unique `(transaction_id, point_lot_id)`, CHECK ≠ 0) |
| 100300 | `loyalty_reward_claims` (unique code hash, idempotency key, claim and refund transaction; CHECK), `loyalty_reward_redemptions` (unique `claim_id` and idempotency key; CHECK) |

Every reference is a composite `(tenant_id, …)` FK. Details: [docs/database/schema.md](../../database/schema.md).

## Code
- **Enums** `app/Enums/Loyalty` (`ProgramType`, `UnitType`, `ProgramStatus`, `TransactionType`, `RewardType`,
  `RewardStatus`, `ClaimStatus`, `AccountStatus`). Changed: `QrCodeType::Loyalty`, `OfferType::Loyalty` enabled;
  `MediaPurpose::LoyaltyReward`; `EngagementEventType` `loyalty_earn`, `reward_claim`, `reward_redeem`.
- **Models** `app/Models/Loyalty/*` (transactions and allocations immutable); exception `LoyaltyRejected`; DTOs
  `EarningResult`, `ClaimResult`; events `LoyaltyPointsEarned`, `LoyaltyRewardClaimed`, `LoyaltyRewardRedeemed`
  (after commit); listener `RecordLoyaltyEngagement`.
- **Services** `app/Services/Loyalty`: `LoyaltyProgramService`, `LoyaltyEarningService`, `LoyaltyLedgerService`,
  `LoyaltyRewardService`, `LoyaltyExpiryService`, `LoyaltyInput`, `RewardCode`.
- **Jobs** (`routes/console.php`): `ExpireLoyaltyPointsJob` hourly, `ExpireRewardClaimsJob` every 5 minutes,
  `ReconcileLoyaltyJob` daily 04:10; command `loyalty:reconcile`.
- **Integration:** `CustomerVisitService` (earn in the visit transaction; reverse with the visit; `loyalty.award` as
  an allowed permission for the award form), `CustomerPrivacyService` (export, erasure voids claims and forfeits),
  `CampaignEligibilityService` (loyalty offers for members), `QRCodeService`/`QrScanController`/`QRCodeGenerator`
  (loyalty codes), `CampaignBuilder` (loyalty type), `VisitRecorder` (shows what was earned),
  `CustomerVisitRecorded` (carries the earning), `PublicMediaController` (reward images), `EnsureFeatureEnabled`
  (several codes, any one), `NavigationBuilder`/`config/navigation.php` (**Loyalty**), `config/media.php`.
- **HTTP:** `Tenant\Loyalty\LoyaltyController`, `LoyaltyCounterController`; `LoyaltyProgramPolicy`; Livewire
  `LoyaltyProgramBuilder`, `PointsAwardForm`, `RewardRedeemer`; portal `Customer\LoyaltyController` and the
  `Customer\Concerns\PortalForms` trait extracted from `AccountController`; staff customer page shows loyalty
  accounts; rate limiters `loyalty-member`, `loyalty-staff`.
- **Views:** `tenant/loyalty/{index,program,reward,account,award,redeem}`, three Livewire views,
  `customer/{loyalty,loyalty-account,loyalty-claim}`; updated account, customer page, visit recorder, QR generator.
- **Config:** `config/loyalty.php`; 223 Swahili strings.

## Tests changed from Phase 09
- `CampaignManagementTest`: the loyalty offer type now publishes; no offer type is still refused.
- `SecurityBoundaryTest`: the six customer loyalty routes and their limiters.

## Deviations
Recorded in ADR-0020 ("Deviations from the SRS"): extra programme, reward, account, transaction, lot, claim and
redemption columns; the transaction type list; extra routes (lifecycle, reward forms, member page, void, redemption
reversal, award and redeem pages, portal join and voucher page). No new permission codes.
