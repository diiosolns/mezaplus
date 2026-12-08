<?php

namespace App\Services\Campaign;

use App\DTOs\Campaign\IssuedVoucher;
use App\Enums\Campaign\CouponStatus;
use App\Events\Campaign\CouponClaimed;
use App\Exceptions\Campaign\CouponRejected;
use App\Models\Campaign\Campaign;
use App\Models\Campaign\CampaignLimit;
use App\Models\Campaign\Coupon;
use App\Models\Tenancy\Branch;
use App\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * SRS §10 CouponIssuanceService::claim(campaign, context) (ADR-0018 §5–7, §12).
 *
 * A claim is provisional: it gives the holder a voucher code, nothing more. In one transaction
 * it locks the campaign and its campaign_limits row, re-checks eligibility on the locked state,
 * takes one place of the quota and stores the voucher (code as HMAC, suffix and ciphertext;
 * link token as SHA-256). Concurrent claims therefore never pass max_claims, and the database
 * CHECK on the counters is a second guard.
 *
 * Without verified customers (Phase 09) the quota is the real limit: "one per browser" is a
 * convenience enforced by the controller, not a guarantee.
 */
class CouponIssuanceService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly CampaignEligibilityService $eligibility,
    ) {}

    /** @throws CouponRejected */
    public function claim(Campaign $campaign, ?Branch $branch, ?int $visitorId = null): IssuedVoucher
    {
        $tenant = $this->context->tenantOrFail('claim voucher');

        for ($attempt = 0; ; $attempt++) {
            try {
                return DB::transaction(function () use ($tenant, $campaign, $branch, $visitorId): IssuedVoucher {
                    $locked = Campaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();
                    $limits = CampaignLimit::query()->where('campaign_id', $locked->id)->lockForUpdate()->first();
                    $now = now();

                    $check = $this->eligibility->evaluate($locked, $tenant, $branch, $now, CampaignEligibilityService::CLAIM, $limits);
                    if (! $check->eligible) {
                        throw new CouponRejected((string) $check->reason, (string) $check->message);
                    }

                    $limits->forceFill(['claimed_count' => $limits->claimed_count + 1])->save();

                    $code = VoucherCode::generate();
                    $token = VoucherCode::token();
                    $expires = $now->copy()->addMinutes($locked->voucher_validity_minutes);
                    if ($locked->ends_at !== null && $locked->ends_at->lt($expires)) {
                        $expires = $locked->ends_at->copy();
                    }

                    $coupon = new Coupon;
                    $coupon->forceFill([
                        'campaign_id' => $locked->id,
                        'visitor_id' => $visitorId,
                        'branch_id' => $branch?->id,
                        'code_hash' => VoucherCode::hash($tenant->id, $code),
                        'code_suffix' => VoucherCode::suffix($code),
                        'code_ciphertext' => Crypt::encryptString($code),
                        'access_token_hash' => VoucherCode::tokenHash($token),
                        'status' => CouponStatus::Claimed,
                        'claimed_at' => $now,
                        'expires_at' => $expires,
                    ])->save();

                    CouponClaimed::dispatch($tenant->id, $coupon->id, $locked->id, $branch?->id, $visitorId);

                    return new IssuedVoucher($coupon, $code, $token);
                }, 3);
            } catch (UniqueConstraintViolationException $e) {
                // A code collision (about 1 in 10^15 per pair): roll back and draw again.
                if ($attempt >= 2) {
                    throw $e;
                }
            }
        }
    }

    /**
     * The voucher behind a holder's private link, or null. The token is compared in constant
     * time; a wrong, malformed or missing token looks the same as an unknown voucher.
     */
    public function forHolder(string $publicId, string $token): ?Coupon
    {
        if (preg_match('/^[0-9A-Z]{26}$/', $publicId) !== 1 || ! VoucherCode::isWellFormedToken($token)) {
            return null;
        }

        $coupon = Coupon::query()->where('public_id', $publicId)->first();
        if ($coupon === null || ! hash_equals($coupon->access_token_hash, VoucherCode::tokenHash($token))) {
            return null;
        }

        return $coupon;
    }

    /** The plain code, for the holder's own page only. */
    public function revealCode(Coupon $coupon): string
    {
        return VoucherCode::display(Crypt::decryptString($coupon->code_ciphertext));
    }
}
