# ADR-0018: Promotional campaigns, coupons and redemption

- Status: Accepted. The owner approved all 19 Phase 08 decisions on 2026-12-08.
- Scope: SRS §05 (campaign module, offer types, rules, fraud controls), §07.6 (campaign and coupon tables), §08
  (`campaigns.*`, `coupons.*`), §09.2 and §09.3 (workspace and customer routes), §10 (CampaignService,
  CampaignEligibilityService, CampaignSelectionService, CouponIssuanceService, CouponRedemptionService, events, jobs),
  §11 (CampaignBuilder, CouponValidator), §12 (security), §13 (acceptance).

## Context

Phase 07 delivered the anonymous customer portal, printed QR codes and visitor measurement. Restaurants now need
offers that bring customers back, and cashiers need to apply them at the till without being cheated. Customers are
still anonymous: identity and verification arrive in Phase 09, loyalty in Phase 10. There is no ordering or POS in
MezaPlus (SRS exclusion), so the cashier confirms the receipt by hand. Fairness rules that need to know who a person
is (one per customer, birthday, returning customer) cannot be enforced yet, and the design must not pretend that a
browser cookie proves who someone is.

## Decision

1. **Offer types.** A campaign has a *reward* (`percentage`, `fixed` amount, `free_item`, `bogo`: buy one get the
   cheapest eligible one free) and an *occasion* (`offer_type`): `standard`, `happy_hour` (needs at least one
   day-and-time window) or `spending` (needs a minimum spend). `welcome`, `returning`, `birthday`, `exclusive` and
   `loyalty` are shown in the builder but disabled with "Needs verified customers (coming in a later update)" until
   Phases 09–10. Random rewards are excluded.
2. **Rules.** Rules are data, never code: `campaign_rules.rule_type` is limited to `min_spend` and
   `min_eligible_quantity`, both with operator `gte` and a numeric value, enforced by the service and by the CHECK
   constraint `campaign_rules_allowlist_chk`. The audience is `campaigns.audience` (`anyone` now; `verified` reserved).
   Branches, items, categories and day/time windows are their own tables (`campaign_branches`, `campaign_menu_items`,
   `campaign_categories`, `campaign_schedules`).
3. **Lifecycle.** `draft` → publish → `scheduled` (start in the future) or `active` → `paused` ↔ `active` → `ended`
   → `archived`; a draft can also be archived. The scheduler starts and ends campaigns on their dates. A draft is fully
   editable. A published campaign can still be edited until its first voucher; after that the reward, conditions,
   branches, items, times and voucher validity are locked, while the texts, the end date and the quota stay editable
   (the quota only upwards: never below the vouchers already claimed). The start of a running campaign cannot change.
   An ended campaign cannot be changed.
4. **Plan limit.** `campaigns.limit` counts scheduled, active and paused campaigns (drafts, ended and archived do not
   count). Publishing reserves one place under the restaurant row lock (`FeatureAccessService::reserve`); resuming
   re-checks with 0 because a paused campaign already holds its place. The module needs the features
   `campaigns.enabled` (staff screens, offers) and `coupons.enabled` (offers, vouchers).
5. **Anonymous claims.** Only `anyone` offers can be claimed. The quota (`campaign_limits.max_claims`) is the real
   limit and is required to publish. A browser that already holds a usable voucher for the offer gets the same voucher
   back (a convenience, documented as such: clearing cookies or another phone gets another voucher). The per-customer
   limit (`per_customer_limit`) stays unused until Phase 09. The claim stores the visitor session when there is one.
6. **Voucher code.** 10 characters of Crockford base32 from a CSPRNG (about 50 bits), shown as `XXXXX-XXXXX`; input
   is case-insensitive and tolerant (`O`→`0`, `I`/`L`→`1`, spaces and dashes ignored). Stored as
   `code_hash = HMAC-SHA256('voucher|tenant|code', APP_KEY)` (unique per restaurant), `code_suffix` (last 4, for staff
   lists) and `code_ciphertext` (Laravel encryption, so the holder's page can show it). The plain code is never stored,
   logged or audited.
7. **Voucher link.** The holder's page is `/r/{slug}/voucher/{publicId}?t={token}` with a 40-character random token;
   only `sha256(token)` is stored and compared with `hash_equals`. Without the token the page is a 404. Pages carry
   `Cache-Control: no-store`, `Referrer-Policy: no-referrer` and `X-Robots-Tag: noindex, nofollow`. An HttpOnly
   cookie (`mezaplus_vouchers`, path `/r/{slug}`, at most 10 entries) lists this browser's vouchers on
   `/r/{slug}/vouchers`. The code is shown only while the voucher can be used.
8. **Claim protection.** The portal has no session and no CSRF middleware (ADR-0017 §10), so the claim form carries a
   signed, single-use, 15-minute token `HMAC(restaurant, offer, expiry, random id, nonce)` bound to an HttpOnly nonce
   cookie (`mezaplus_claim`, SameSite=Lax). The POST must also come with an `Origin` (or `Referer`) of this site (403
   otherwise); bad, expired or reused tokens get 419. Rate limit `offer-claim`: 10 per minute per IP.
   `SecurityBoundaryTest` now lists the 11 customer routes and asserts the claim is the only POST and is throttled.
9. **Validate vs redeem.** *Validate* is read-only (`coupons.validate`: waiter, cashier, branch manager, manager,
   owner) and shows whether the voucher can be used at the chosen branch and what the cashier must check. *Redeem*
   (`coupons.redeem`: cashier, branch manager, manager, owner) needs the receipt number, the purchase amount and, for
   item offers, the ticked qualifying items with quantities; the server computes the discount. Each redeem carries an
   idempotency key (`Idempotency-Key` header or form field): the same key and voucher replays the first result; the
   same key with another voucher is refused. The transaction locks campaign → limits → coupon in that order; the
   unique key on `coupon_redemptions.coupon_id` is the last line of defence.
10. **Discount.** Percentage of the eligible amount (the whole purchase when the offer has no items) with an optional
    cap; fixed amount at most the eligible amount; free item at the item's branch price (or base price), only when it
    is ticked on the receipt; BOGO: the cheapest ticked eligible unit, needing at least two. Eligible amount = ticked
    items × branch price, never more than the purchase. All arithmetic in integer cents (`Money`), stored as
    DECIMAL(18,2). Non-stackable vouchers: one per receipt (the receipt reference is normalised to `receipt_key` and
    checked with `FOR UPDATE` per branch).
11. **Reversal.** `coupons.reverse` (owner, manager) with a reason of 5–255 characters, within 7 days of the
    redemption. It writes `coupon_redemption_reversals`, marks the redemption reversed, **voids** the coupon (it cannot
    be used again) and decrements `redeemed_count`. Audited as `coupon.redemption_reversed`.
12. **Expiry.** `expires_at` = the earlier of claim time + `voucher_validity_minutes` (15 minutes to 90 days; the builder offers 1 hour to 30 days) and the
    campaign end. Pausing or ending a campaign stops new claims but keeps claimed vouchers redeemable until they
    expire. `ExpireCouponsJob` (every 5 minutes) marks expired vouchers; every check also compares `expires_at`
    synchronously, so a late job never lets an expired voucher through. `ProcessCampaignSchedulesJob` (every minute)
    starts scheduled and ends past-due campaigns.
13. **Restricted subscription.** Offers are hidden, claiming and publishing are blocked, the campaign screens follow
    `subscription.active`; vouchers already issued can still be validated and redeemed
    (`billing.restricted.redeem_issued_vouchers`, ADR-0014), so the voucher routes sit outside `subscription.active`
    (inside `tenant.active`) and the holder's voucher pages stay reachable while the menu is hidden.
14. **Scope.** Creating, editing, publishing, pausing and archiving campaigns need all-branch scope (an offer can run
    at several branches). Validate and redeem need the chosen branch to be in the member's branches **and** in the
    campaign's branches.
15. **No rewards for reviews.** The builder warns while typing and the service refuses to save or publish titles,
    descriptions or terms that ask for reviews or ratings (English and Swahili word list, e.g. review, rating, stars,
    Google, TripAdvisor, maoni, nyota, tathmini).
16. **QR campaign type.** `QrCodeType::Campaign` ("Offer") is enabled. The code points at a campaign (FK
    `qr_codes_campaign_fk (tenant_id, campaign_id)` → `campaigns`, restrict); a scan opens the offer page while the
    offer is live, otherwise the restaurant menu. New offer codes need a campaign that has not ended.
17. **Banner.** `MediaPurpose::CampaignBanner` (800×300 minimum, stored within 1600×900, WebP), public through
    `/r/{slug}/media/{id}` only while its campaign is scheduled or active.
18. **Engagement.** New `engagement_events` types `offer_view`, `coupon_claim`, `coupon_redeem` (subject = campaign or
    coupon), written failure-safe by `ScanTrackingService` and the `RecordCouponEngagement` listener of the
    after-commit events `CouponClaimed` and `CouponRedeemed`.
19. **Schema deviations** (see below).

### Further choices
- Day-and-time windows cannot cross midnight (start < end on the same day; CHECK `campaign_schedules_window_chk`);
  times are in the restaurant timezone and dates are stored in UTC.
- Item prices for discounts use the branch price of the item (`menu_item_branches`), not sizes or add-ons.
- Route names follow SRS §09.2: `tenant.campaigns.pause`, `.resume`, `.end`, `.archive`, and `tenant.coupons.validate`,
  `.redeem`, `.reverse`. `POST /coupons/validate` and `/coupons/redeem` answer JSON for till integrations (201 new
  redemption, 200 replay, 403, 404, 409 conflict, 422 validation); the **Vouchers** screen uses the Livewire
  `CouponValidator`.
- Branches with campaigns, vouchers or redemptions cannot be deleted (deactivate them); an item that is the free item
  of an offer cannot be deleted (archive it).
- The selection of running offers is cached 60 s per restaurant (`campaigns:running:{tenant}`) and cleared after any
  campaign change; eligibility is always evaluated live.

## Deviations from the SRS (owner approved)
- `campaigns`: added `audience`, `terms`, `voucher_validity_minutes`, `created_by`, `published_at`, `paused_at`,
  `ended_at`, `archived_at`.
- `coupons`: added `access_token_hash`, `code_ciphertext`, `branch_id` (where it was claimed), `redeemed_at`,
  `voided_at`; `visitor_id` instead of a customer until Phase 09 (`customer_id` nullable without FK).
- `coupon_redemptions`: added `public_id`, `campaign_id`, `idempotency_key`, `eligible_amount`, `qualifying_items`,
  `receipt_key`, `reversed_at`.
- `campaign_limits.per_customer_limit` exists but is not used until Phase 09.

## Consequences
- Fraud control at the till still depends on staff checking the receipt; MezaPlus prevents double use, replay,
  wrong branch, wrong time and over-quota, not a dishonest cashier. Redemptions are attributed and audited.
- "One per person" cannot be guaranteed before Phase 09; restaurants set the quota knowing that.
- Rotating `APP_KEY` makes existing voucher codes unfindable (the hash and the ciphertext both depend on it).
- Phase 09 must add `customer_id` foreign keys, verified-audience offers and the per-customer limit; Phase 10 adds
  loyalty offers.
