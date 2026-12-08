# Phase 10 plan: Points, visit stamps and rewards

- **SRS:** §06 (loyalty module), §07.7 (loyalty tables), §08 (`loyalty.*` permissions), §09.2 and §09.3 (routes),
  §10 (LoyaltyProgramService, LoyaltyEarningService, LoyaltyLedgerService, LoyaltyRewardService,
  LoyaltyExpiryService; LoyaltyProgramBuilder, PointsAwardForm), §11 (plan features), §12 (security), §13 (jobs).
- **Base:** `main` @ `96dccbf` (Phase 09 merged and recorded).
- **Branch:** `phase/10-loyalty`.
- **Decisions:** before implementing expiry, refund and reversal behaviour the owner was asked 20 questions
  (including restoring expired lots); the owner approved all 20 recommendations on 2026-12-08. They are recorded in
  [ADR-0020](../../decisions/ADR-0020-loyalty-points-stamps-and-rewards.md) with the state machines, invariants and
  lock order.
- **Acceptance (phase prompt):** points/stamps earned correctly, duplicate receipts blocked, no negative balance,
  expiry only unused units, concurrent claims safe, reward voucher single-use, reversal and reconciliation tests,
  branch and tenant isolation.

## Scope
1. **Schema (additive, 3 migrations):** `loyalty_programs`, `loyalty_program_branches`, `loyalty_rewards`,
   `loyalty_accounts`, `loyalty_transactions`, `loyalty_point_lots`, `loyalty_point_allocations`,
   `loyalty_reward_claims`, `loyalty_reward_redemptions`; tenant composite FKs, CHECKs, unique idempotency keys.
2. **Services:** programme, earning, ledger (credit/debit/refund/expire/forfeit/reconcile), rewards (claim, redeem,
   void, reversal, expiry), expiry; `RewardCode`; DTOs; events after commit; jobs and `loyalty:reconcile`.
3. **Staff UI:** Loyalty overview, `LoyaltyProgramBuilder`, reward forms, member page with adjust/void,
   `PointsAwardForm`, `RewardRedeemer`; earning shown on `VisitRecorder`; loyalty card on the customer page.
4. **Portal:** loyalty landing and rewards, join, claim, *My loyalty*, private voucher page; account card.
5. **Integration:** verified visits earn in the visit transaction; visit reversal reverses earning; loyalty QR
   codes; members-only loyalty offers; privacy export and erasure; engagement events.
6. **Tests:** earning, ledger, rewards, integration (screens, portal, QR, offers, privacy, isolation) and real-MySQL
   concurrency; updated Phase 08–09 tests; Swahili coverage.
7. **Docs:** ADR-0020, reference docs, admin guide, phase records, screenshots; Phase 11 prerequisites.

## Out of scope
Tiers, cashback, transfers between customers or restaurants (no transfer exists anywhere), marketing messages,
analytics and feedback (Phase 11), production deployment.

## Risks
- Earning honesty depends on the cashier checking the receipt; MezaPlus blocks reuse, replays and wrong branches.
- If the queue stops, due points are not recorded as expired (they are still unusable: every spend expires due lots
  first) and unused reward vouchers are not refunded until the job runs again.
- A visit whose points were spent cannot be reversed until a reward is cancelled or the balance adjusted.
- Rotating `APP_KEY` makes stored reward voucher codes unreadable and unfindable.
