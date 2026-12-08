<?php

namespace App\Services\Loyalty;

use App\Enums\Loyalty\ClaimStatus;
use App\Enums\Loyalty\UnitType;
use App\Models\Loyalty\LoyaltyAccount;
use App\Models\Loyalty\LoyaltyPointLot;
use App\Models\Loyalty\LoyaltyRewardClaim;
use App\Models\Tenancy\Tenant;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * SRS §10 LoyaltyExpiryService: expire unused points (ADR-0020 §8, §11).
 *
 * - Lots: only the unused remainder of a lot past expires_at, once (expired_at set; the
 *   idempotency key expire:lot:{id} is unique). Spent units have left the lot through
 *   allocations and can never expire. Each account is handled in its own transaction with the
 *   account and its lots locked (the same order as every other loyalty write).
 * - Reward vouchers: issued vouchers past their expiry become expired and their units are
 *   refunded (LoyaltyRewardService::expire).
 *
 * Both run for every restaurant inside that restaurant's context, in batches; a failure of one
 * account is logged and the rest continue.
 */
class LoyaltyExpiryService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly LoyaltyLedgerService $ledger,
        private readonly LoyaltyRewardService $rewards,
    ) {}

    /** @return array{accounts: int, lots: int} */
    public function expireLots(?int $limit = null): array
    {
        $limit ??= (int) config('loyalty.expiry_batch', 500);
        $due = LoyaltyPointLot::acrossTenants()->where('remaining_points', '>', 0)->whereNull('expired_at')
            ->where('expires_at', '<=', now())->orderBy('expires_at')->limit($limit)
            ->get(['tenant_id', 'account_id'])->unique('account_id');

        $lots = 0;
        foreach ($due as $row) {
            $tenant = Tenant::query()->find($row->tenant_id);
            if ($tenant === null) {
                continue;
            }
            try {
                $lots += $this->context->run($tenant, fn (): int => DB::transaction(function () use ($row): int {
                    $account = LoyaltyAccount::query()->whereKey($row->account_id)->lockForUpdate()->firstOrFail();
                    $count = 0;
                    foreach (UnitType::cases() as $unit) {
                        $count += $this->ledger->expireDue($account, $unit);
                    }

                    return $count;
                }));
            } catch (Throwable $e) {
                Log::warning('loyalty.expire_lots_failed', ['account_id' => $row->account_id, 'error' => $e->getMessage()]);
            }
        }

        return ['accounts' => $due->count(), 'lots' => $lots];
    }

    public function expireClaims(?int $limit = null): int
    {
        $limit ??= (int) config('loyalty.expiry_batch', 500);
        $due = LoyaltyRewardClaim::acrossTenants()->where('status', ClaimStatus::Issued->value)->where('expires_at', '<=', now())
            ->orderBy('expires_at')->limit($limit)->get();

        $expired = 0;
        foreach ($due as $claim) {
            $tenant = Tenant::query()->find($claim->tenant_id);
            if ($tenant === null) {
                continue;
            }
            try {
                if ($this->context->run($tenant, fn (): bool => $this->rewards->expire($claim))) {
                    $expired++;
                }
            } catch (Throwable $e) {
                Log::warning('loyalty.expire_claim_failed', ['claim_id' => $claim->id, 'error' => $e->getMessage()]);
            }
        }

        return $expired;
    }
}
