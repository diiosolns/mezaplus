# ADR-0020: Loyalty points, visit stamps and rewards

- Status: Accepted. The owner approved all 20 Phase 10 decisions on 2026-12-08.
- Scope: SRS §06 (loyalty module), §07.7 (`loyalty_programs`, `loyalty_program_branches`, `loyalty_accounts`,
  `loyalty_transactions`, `loyalty_point_lots`, `loyalty_point_allocations`, `loyalty_rewards`,
  `loyalty_reward_claims`, `loyalty_reward_redemptions`), §08 (loyalty permissions), §09.2 and §09.3 (routes), §10
  (LoyaltyProgramService, LoyaltyEarningService, LoyaltyLedgerService, LoyaltyRewardService, LoyaltyExpiryService,
  LoyaltyProgramBuilder, PointsAwardForm), §11 (plan features), §12 (security), §13 (scheduled jobs).

## Context

Phase 09 gave customers verified identities and staff-verified visits (receipt once per branch, ADR-0019 §11).
The SRS asks for points and visit-based programmes on top of that: earning, rewards and their redemption, expiry,
reversal and reconciliation, without balances that can be edited directly, without negative balances and without
any transfer between restaurants. Hosting is cPanel without Redis (ADR-0001); jobs run from the scheduler. Money is
DECIMAL(18,2), loyalty units are signed BIGINT.

## Decision

1. **One live programme per restaurant**, points (`points`) or stamps (`visits`). Lifecycle draft → active ↔ paused
   → archived (a draft can be archived too). A generated column `live_marker` (1 when active or paused, else NULL)
   with a unique key `(tenant_id, live_marker)` makes a second live programme impossible even under a race. The type
   is fixed once any customer has joined. Configuring needs `loyalty.configure` and all-branch scope.
2. **Plan.** Points need `loyalty.points.enabled`, stamps `loyalty.visits.enabled`; every save and activation
   checks the feature. On a restricted subscription (or a plan without the feature) earning and claiming stop,
   balances are kept, and reward vouchers already issued stay redeemable (the redeem routes sit outside
   `subscription.active` and the feature middleware; `LoyaltyRewardService::redeemable()` decides).
3. **Members.** Only verified, active customers. Joining happens automatically at the first earning or with the
   Join button on the portal; no marketing consent is needed. Each account gets a random 8-digit membership number,
   unique per restaurant.
4. **Earning only from verified visits** (`customer_visits`, ADR-0019 §11) at programme branches. The visit and its
   earning are written in one transaction (`CustomerVisitService::create()` calls
   `LoyaltyEarningService::earnForVisit()`); visits recorded when redeeming a voucher earn too. One earning per visit:
   idempotency keys `earn:visit:{id}`, `bonus:welcome:visit:{id}`, `bonus:birthday:visit:{id}` are unique per
   restaurant, and the receipt is unique per branch (Phase 09). The award form (`PointsAwardForm`,
   `POST /loyalty/award`) records the visit, which earns.
5. **Rules.** Points = floor(amount paid ÷ spend unit) × rate, computed in integer cents (no floating point);
   amount paid = purchase − voucher discount of the linked redemption. Below the minimum spend nothing is earned
   (and the customer does not join). Stamps: rate per visit, at most `loyalty.stamps_per_branch_per_day` (1) stamp
   visit per customer per branch per local day.
6. **Bonuses.** Welcome bonus once, with the first earning (`welcome_bonus_at`). Birthday bonus once per year, on a
   visit within ±7 days of the birthday, when the birthday was saved at least 30 days earlier (Phase 09 rules,
   `birthday_bonus_year`). Bonuses are separate `bonus` transactions with their own lots.
7. **Lots and allocation.** Every credit (earn, bonus, adjustment credit, refund of an expired share) creates a
   `loyalty_point_lots` row; stamps use lots too. A debit takes from open lots in this order: lots preferred by the
   operation (a reversal's own lot), then earliest `expires_at` first, never-expiring lots last, ties by oldest id.
   Each take is a `loyalty_point_allocations` row (signed points); lots are locked in that order.
8. **Expiry.** `expiry_days` is optional (1–3650). A changed value applies to new lots only. The hourly job
   `ExpireLoyaltyPointsJob` and every debit (before allocating) expire only the unused remainder of a due lot, once:
   key `expire:lot:{id}`, `expired_at` set, CHECK `expired_at IS NULL OR remaining_points = 0`.
9. **Visit reversal** (Phase 09 `visits.reverse`) also reverses the visit's earning and bonuses (`reverse`
   transactions with `reverses_id`, unique), taking from the visit's own lot first, then others. When the account
   no longer holds enough units the reversal is refused (`loyalty_spent`) and nothing changes: balances never go
   negative. Welcome/birthday markers are reset so the bonus can be earned again.
10. **Claims and vouchers.** A claim deducts at once (`claim` transaction) and issues a 10-character Crockford
    voucher (`RewardCode`): stored as an HMAC (`loyalty-reward|tenant|code`), a last-4 suffix and an encrypted copy
    shown only to its owner. Valid `validity_days` (default 30, per reward). Staff redeem it once
    (`loyalty_reward_redemptions.claim_id` unique, request idempotency key), with a receipt and an optional amount.
11. **Refunds.** A claim that expires unused (job every 5 minutes), is voided, or whose redemption is reversed gives
    its units back to the lots they came from (`refund`, key `refund:claim:{id}`); the share whose lot has expired
    meanwhile goes into a new lot valid `loyalty.refund_lot_days` (30) days. Stock (`claimed_count`) is released.
12. **Redemption reversal**: `loyalty.adjust`, within `loyalty.redemption_reversal_days` (7), with a reason → claim
    void plus refund. Voiding an unused voucher also needs `loyalty.adjust` and a reason.
13. **Rewards**: free item (menu item of this restaurant), fixed amount off, or percentage (1–100, optional cap);
    optional stock and per-customer limit (issued + used claims count); optional image (`loyalty_reward` media,
    public while the reward is active in a live programme); statuses active, inactive ("Hidden"), archived.
14. **Adjustments**: `loyalty.adjust`, reason 5–255 characters, at most `loyalty.max_adjustment` (100,000) units,
    idempotency key, audited (`loyalty.adjusted`). A credit creates a lot with the programme's expiry; a debit is
    refused below zero. There is no way to edit a balance column directly.
15. **Paused**: no earning; claims and redemption allowed. **Archived**: no earning, no claims; vouchers already
    issued are redeemable until they expire.
16. **Branches**: earning only at programme branches; redemption at any programme branch within the staff member's
    branch scope (`loyalty.redeem` per branch).
17. **QR and offers.** QR type `loyalty` is enabled (needs the plan feature, no branch or table) and opens
    `/r/{slug}/loyalty`. Offer type `loyalty` is enabled: members of the live programme only, costs no points.
    **Implementation choice:** a loyalty offer is a personal offer (verified audience), so marketing consent is
    required as for other personal offers (ADR-0019 §13).
18. **Privacy.** The customer data export includes loyalty accounts, history and reward claims. Erasure voids open
    claims without refund, forfeits every remaining unit (`forfeit`, key `forfeit:account:{id}:{unit}`) and closes
    the account. Loyalty activity updates `last_activity_at` and counts as retention activity (engagement events
    `loyalty_earn`, `reward_claim`, `reward_redeem`).
19. **Reconciliation.** `php artisan loyalty:reconcile` and the daily job (04:10) check, per account: balance column
    = sum of signed transactions = sum of open lot remainders = last `balance_after`; per lot, original + allocations
    = remaining; per transaction, amount = its allocations plus the lot it created. Differences are logged and audited
    (`loyalty.reconcile_mismatch`); nothing is repaired automatically.
20. **No transfer** of units between customers or restaurants exists in any service or route.

### State machines

- Programme: `draft → active`, `active ↔ paused`, `draft|active|paused → archived` (terminal).
- Account: `active → closed` (erasure; terminal).
- Claim: `issued → redeemed`, `issued → expired` (refund), `issued → void` (refund), `redeemed → void` (redemption
  reversed, refund). A claim of a closed account is voided without refund.
- Lot: open (`remaining > 0`, not expired) → spent (`remaining = 0`) or expired (`expired_at`, `remaining = 0`);
  a refund can reopen a spent lot that has not expired.

### Invariants (database CHECKs and unique keys)

- Accounts: `points_balance >= 0 AND stamps_balance >= 0`; closed exactly when `closed_at` is set.
- Transactions: `amount <> 0`, `balance_after >= 0`, sign fixed per type (earn, bonus, refund positive; claim,
  expire, forfeit, reverse negative; adjust either), and a `reverse` row must name `reverses_id`.
- Lots: `original_points > 0`, `remaining_points <= original_points` (both unsigned, so never negative),
  `expired_at IS NULL OR remaining_points = 0`. Allocations: `points <> 0`.
- Claims: `units_spent > 0`, `expires_at > claimed_at`, a redeemed claim has `redeemed_at`, void exactly when
  `voided_at` is set, an expired claim has its `refund_transaction_id`. Rewards: `claimed_count <= stock_limit`.
- Unique: idempotency key per restaurant; `reverses_id`; earning transaction per lot; (transaction, lot) per
  allocation; claim per redemption; claim and refund transaction per claim; voucher code hash; claim and
  redemption idempotency keys; membership number per restaurant;
  (customer, programme) per account; one live programme per restaurant.
- Transactions and allocations are immutable (model events throw on update and delete; there is no update path).
- Every foreign key includes `tenant_id` (composite), so rows can never point into another restaurant.

### Lock order

customer → (receipt visits) → reward → account → claim → lots (by id). Earning: customer → visits → account → lots.
Claim: customer → reward → account → lots. Settle (void, expire, reversal): customer → reward → account → claim →
lots. Expiry job: account → lots. Every path takes a subset in the same order, so they cannot deadlock; tests use
a second real MySQL connection to show the waits.

### Deviations from the SRS (approved)

- Extra columns: programme `public_id`, `description`, `min_spend`, `welcome_bonus`, `birthday_bonus`,
  `created_by`, lifecycle timestamps, `live_marker`; reward `public_id`, `reward_item_id`, `image_id`,
  `stock_limit`, `claimed_count`, `per_customer_limit`, `validity_days`, `sort_order`, `max_discount_amount`;
  account `public_id`, `membership_number`, `stamps_balance`, bonus markers, `last_activity_at`, `closed_at`;
  transaction `public_id`, `unit_type`, `balance_after`, `reverses_id`, `idempotency_key`, `reason`,
  `created_by`, `branch_id`; lot `unit_type`, `expired_at`; claim code columns, `refund_transaction_id`,
  void fields; redemption `public_id`, `receipt_key`, reversal fields.
- Transaction types: `earn`, `bonus`, `adjust`, `claim`, `refund`, `reverse`, `expire`, `forfeit`.
- Extra routes: programme lifecycle, reward forms and status/image, member account page, claim void, redemption
  reversal, award and redeem pages, portal join and voucher page (see docs/routes.md).

## Consequences

- Balances can always be rebuilt from the ledger, and the reconciliation job reports any drift.
- A visit whose units were spent cannot be reversed until the reward is cancelled or an adjustment is made; staff
  see a clear message.
- Changing the rate or expiry never rewrites history.
- A further programme type (tiers, cashback) needs a new ADR.
