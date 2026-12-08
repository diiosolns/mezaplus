<?php

namespace App\Services\Loyalty;

use App\Enums\Loyalty\TransactionType;
use App\Enums\Loyalty\UnitType;
use App\Exceptions\Loyalty\LoyaltyRejected;
use App\Models\Loyalty\LoyaltyAccount;
use App\Models\Loyalty\LoyaltyPointAllocation;
use App\Models\Loyalty\LoyaltyPointLot;
use App\Models\Loyalty\LoyaltyTransaction;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The immutable signed ledger (SRS §06 Ledger and Expiry, ADR-0020 §7–8, §11, §19).
 *
 * Every method runs inside the caller's transaction, after the caller has locked the account
 * row (lock order: customer → reward → account → claim → lots; lots are locked in id order).
 *
 * - credit(): one transaction and one lot with its own expiry; the balance summary moves in
 *   the same transaction.
 * - debit(): takes units from open lots, the earliest expiry first (lots that never expire last,
 *   then the oldest), and records an allocation per lot. Due lots are expired first, so expired
 *   units are never spent and spent units never expire. Refuses to go below zero.
 * - refund(): gives a claim's units back to the lots it took them from while those lots are
 *   still open; units whose lot has expired meanwhile go into a new lot valid
 *   `loyalty.refund_lot_days` days (owner decision, ADR-0020 §11).
 * - expireLot(): the unused remainder of one lot, once (expired_at set, remaining 0).
 * - forfeit(): everything left, when the customer is erased.
 *
 * Each entry has an idempotency key unique per restaurant; system keys name their source
 * (earn:visit:{id}, expire:lot:{id}, ...), so a source counts at most once.
 */
class LoyaltyLedgerService
{
    public function credit(
        LoyaltyAccount $account,
        TransactionType $type,
        UnitType $unit,
        int $units,
        string $sourceType,
        ?int $sourceId,
        string $key,
        ?int $branchId = null,
        ?User $actor = null,
        ?string $reason = null,
        ?CarbonInterface $expiresAt = null,
    ): LoyaltyTransaction {
        if ($units <= 0) {
            throw new LogicException('A credit must be positive.');
        }

        $transaction = $this->insert($account, $type, $unit, $units, $sourceType, $sourceId, $key, $branchId, $actor, $reason, null);
        $this->createLot($account, $transaction, $unit, $units, $expiresAt);

        return $transaction;
    }

    /**
     * @param  list<int>  $preferredLotIds  lots to take from first (a reversal takes back from the lot it created)
     *
     * @throws LoyaltyRejected insufficient units
     */
    public function debit(
        LoyaltyAccount $account,
        TransactionType $type,
        UnitType $unit,
        int $units,
        string $sourceType,
        ?int $sourceId,
        string $key,
        ?int $branchId = null,
        ?User $actor = null,
        ?string $reason = null,
        ?int $reversesId = null,
        array $preferredLotIds = [],
    ): LoyaltyTransaction {
        if ($units <= 0) {
            throw new LogicException('A debit must be positive.');
        }
        $this->expireDue($account, $unit);

        $lots = $this->openLots($account, $unit)->sortBy(fn (LoyaltyPointLot $lot): array => [
            in_array($lot->id, $preferredLotIds, true) ? 0 : 1,
            $lot->expires_at === null ? 1 : 0,
            $lot->expires_at?->getTimestamp() ?? 0,
            $lot->id,
        ])->values();

        if ($lots->sum('remaining_points') < $units || $account->balance($unit) < $units) {
            throw new LoyaltyRejected('insufficient', __('There are not enough :unit for this.', ['unit' => mb_strtolower($unit->label())]));
        }

        $transaction = $this->insert($account, $type, $unit, -$units, $sourceType, $sourceId, $key, $branchId, $actor, $reason, $reversesId);
        $left = $units;
        foreach ($lots as $lot) {
            if ($left === 0) {
                break;
            }
            $take = min($left, $lot->remaining_points);
            $this->allocate($transaction, $lot, -$take);
            $left -= $take;
        }

        return $transaction;
    }

    /** Units of a claim back to the account (expired-lot share into a fresh lot). */
    public function refund(LoyaltyAccount $account, LoyaltyTransaction $claimTransaction, string $key, ?User $actor = null, ?string $reason = null): LoyaltyTransaction
    {
        $unit = $claimTransaction->unit_type;
        $units = -$claimTransaction->amount;
        $taken = LoyaltyPointAllocation::query()->where('transaction_id', $claimTransaction->id)->where('points', '<', 0)->orderBy('point_lot_id')->get();
        $lots = LoyaltyPointLot::query()->whereIn('id', $taken->pluck('point_lot_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        $transaction = $this->insert($account, TransactionType::Refund, $unit, $units, LoyaltyTransaction::SOURCE_TRANSACTION, $claimTransaction->id, $key, null, $actor, $reason, null);
        $expiredShare = 0;
        foreach ($taken as $allocation) {
            $lot = $lots[$allocation->point_lot_id];
            if ($lot->isOpen()) {
                $this->allocate($transaction, $lot, -$allocation->points);
            } else {
                $expiredShare += -$allocation->points;
            }
        }
        if ($expiredShare > 0) {
            $this->createLot($account, $transaction, $unit, $expiredShare, now()->addDays((int) config('loyalty.refund_lot_days', 30)));
        }

        return $transaction;
    }

    /** The unused remainder of a lot past its expiry (lot locked by the caller). */
    public function expireLot(LoyaltyAccount $account, LoyaltyPointLot $lot): ?LoyaltyTransaction
    {
        if ($lot->expired_at !== null || $lot->remaining_points === 0 || $lot->expires_at === null || $lot->expires_at->isFuture()) {
            return null;
        }

        $transaction = $this->insert($account, TransactionType::Expire, $lot->unit_type, -$lot->remaining_points,
            LoyaltyTransaction::SOURCE_LOT, $lot->id, 'expire:lot:'.$lot->id, null, null, null, null);
        $this->allocate($transaction, $lot, -$lot->remaining_points, expire: true);

        return $transaction;
    }

    /** Expire the account's due lots of a unit (before spending, so expired units are never spent). */
    public function expireDue(LoyaltyAccount $account, UnitType $unit): int
    {
        $count = 0;
        $due = LoyaltyPointLot::query()->where('account_id', $account->id)->where('unit_type', $unit->value)
            ->where('remaining_points', '>', 0)->whereNull('expired_at')->where('expires_at', '<=', now())
            ->orderBy('id')->lockForUpdate()->get();
        foreach ($due as $lot) {
            if ($this->expireLot($account, $lot) !== null) {
                $count++;
            }
        }

        return $count;
    }

    /** Everything left on the account (erasure): one forfeit entry per unit with units. */
    public function forfeit(LoyaltyAccount $account, ?User $actor = null): void
    {
        foreach (UnitType::cases() as $unit) {
            $lots = LoyaltyPointLot::query()->where('account_id', $account->id)->where('unit_type', $unit->value)
                ->where('remaining_points', '>', 0)->orderBy('id')->lockForUpdate()->get();
            $units = (int) $lots->sum('remaining_points');
            if ($units === 0) {
                continue;
            }
            $transaction = $this->insert($account, TransactionType::Forfeit, $unit, -$units, LoyaltyTransaction::SOURCE_ACCOUNT, $account->id,
                'forfeit:account:'.$account->id.':'.$unit->value, null, $actor, null, null);
            foreach ($lots as $lot) {
                $this->allocate($transaction, $lot, -$lot->remaining_points);
            }
        }
    }

    /** Units the account can spend now (open lots only). */
    public function available(LoyaltyAccount $account, UnitType $unit): int
    {
        return (int) LoyaltyPointLot::query()->where('account_id', $account->id)->where('unit_type', $unit->value)
            ->where('remaining_points', '>', 0)->whereNull('expired_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->sum('remaining_points');
    }

    public function findByKey(string $key): ?LoyaltyTransaction
    {
        return LoyaltyTransaction::query()->where('idempotency_key', $key)->first();
    }

    /**
     * Invariants of one account (ADR-0020 §19). Empty when everything agrees.
     *
     * @return list<string>
     */
    public function reconcile(LoyaltyAccount $account): array
    {
        $problems = [];
        foreach (UnitType::cases() as $unit) {
            $ledger = (int) LoyaltyTransaction::acrossTenants()->where('account_id', $account->id)->where('unit_type', $unit->value)->sum('amount');
            $lots = (int) LoyaltyPointLot::acrossTenants()->where('account_id', $account->id)->where('unit_type', $unit->value)->sum('remaining_points');
            $balance = $account->balance($unit);
            if ($ledger !== $balance) {
                $problems[] = "{$unit->value}: balance {$balance} but ledger sum {$ledger}";
            }
            if ($lots !== $balance) {
                $problems[] = "{$unit->value}: balance {$balance} but unused lots {$lots}";
            }
            $last = LoyaltyTransaction::acrossTenants()->where('account_id', $account->id)->where('unit_type', $unit->value)->orderByDesc('id')->value('balance_after');
            if ($last !== null && (int) $last !== $balance) {
                $problems[] = "{$unit->value}: balance {$balance} but last balance_after {$last}";
            }
        }

        $lotRows = DB::table('loyalty_point_lots as l')
            ->leftJoin('loyalty_point_allocations as a', 'a.point_lot_id', '=', 'l.id')
            ->where('l.account_id', $account->id)
            ->groupBy('l.id', 'l.original_points', 'l.remaining_points')
            ->select('l.id', 'l.original_points', 'l.remaining_points', DB::raw('COALESCE(SUM(a.points), 0) as moved'))
            ->get();
        foreach ($lotRows as $row) {
            if ((int) $row->original_points + (int) $row->moved !== (int) $row->remaining_points) {
                $problems[] = "lot {$row->id}: original {$row->original_points} + allocations {$row->moved} ≠ remaining {$row->remaining_points}";
            }
        }

        $txRows = DB::table('loyalty_transactions as t')
            ->leftJoin('loyalty_point_allocations as a', 'a.transaction_id', '=', 't.id')
            ->leftJoin('loyalty_point_lots as l', 'l.earning_transaction_id', '=', 't.id')
            ->where('t.account_id', $account->id)
            ->groupBy('t.id', 't.amount', 'l.original_points')
            ->select('t.id', 't.amount', DB::raw('COALESCE(SUM(a.points), 0) as moved'), DB::raw('COALESCE(l.original_points, 0) as created'))
            ->get();
        foreach ($txRows as $row) {
            if ((int) $row->moved + (int) $row->created !== (int) $row->amount) {
                $problems[] = "transaction {$row->id}: amount {$row->amount} ≠ allocations {$row->moved} + new lot {$row->created}";
            }
        }

        return $problems;
    }

    private function insert(LoyaltyAccount $account, TransactionType $type, UnitType $unit, int $amount, string $sourceType, ?int $sourceId, string $key, ?int $branchId, ?User $actor, ?string $reason, ?int $reversesId): LoyaltyTransaction
    {
        $column = $unit->balanceColumn();
        $balance = $account->balance($unit) + $amount;
        if ($balance < 0) {
            throw new LoyaltyRejected('insufficient', __('There are not enough :unit for this.', ['unit' => mb_strtolower($unit->label())]));
        }

        $transaction = new LoyaltyTransaction;
        $transaction->forceFill([
            'tenant_id' => $account->tenant_id,
            'account_id' => $account->id,
            'branch_id' => $branchId,
            'transaction_type' => $type,
            'unit_type' => $unit,
            'amount' => $amount,
            'balance_after' => $balance,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'reverses_id' => $reversesId,
            'idempotency_key' => $key,
            'reason' => $reason,
            'created_by' => $actor?->id,
            'occurred_at' => now(),
        ])->save();

        $account->forceFill([$column => $balance, 'last_activity_at' => now()])->save();

        return $transaction;
    }

    private function createLot(LoyaltyAccount $account, LoyaltyTransaction $transaction, UnitType $unit, int $units, ?CarbonInterface $expiresAt): LoyaltyPointLot
    {
        $lot = new LoyaltyPointLot;
        $lot->forceFill([
            'tenant_id' => $account->tenant_id,
            'account_id' => $account->id,
            'earning_transaction_id' => $transaction->id,
            'unit_type' => $unit,
            'original_points' => $units,
            'remaining_points' => $units,
            'expires_at' => $expiresAt,
        ])->save();

        return $lot;
    }

    private function allocate(LoyaltyTransaction $transaction, LoyaltyPointLot $lot, int $points, bool $expire = false): void
    {
        $allocation = new LoyaltyPointAllocation;
        $allocation->forceFill([
            'tenant_id' => $transaction->tenant_id,
            'transaction_id' => $transaction->id,
            'point_lot_id' => $lot->id,
            'points' => $points,
        ])->save();

        $remaining = $lot->remaining_points + $points;
        if ($remaining < 0 || $remaining > $lot->original_points) {
            throw new LogicException('Lot allocation out of range.');
        }
        $lot->forceFill(['remaining_points' => $remaining] + ($expire ? ['expired_at' => now()] : []))->save();
    }

    /** @return Collection<int, LoyaltyPointLot> open lots of a unit, locked in id order */
    private function openLots(LoyaltyAccount $account, UnitType $unit): Collection
    {
        return LoyaltyPointLot::query()->where('account_id', $account->id)->where('unit_type', $unit->value)
            ->where('remaining_points', '>', 0)->whereNull('expired_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderBy('id')->lockForUpdate()->get();
    }
}
