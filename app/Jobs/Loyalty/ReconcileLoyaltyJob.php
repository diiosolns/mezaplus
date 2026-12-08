<?php

namespace App\Jobs\Loyalty;

use App\Models\Loyalty\LoyaltyAccount;
use App\Models\Tenancy\Tenant;
use App\Services\Audit\AuditService;
use App\Services\Loyalty\LoyaltyLedgerService;
use App\Support\TenantContext;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Daily reconciliation (ADR-0020 §19): for every account, balance = ledger sum = unused lots, and
 * every lot and entry adds up with its allocations. Mismatches are logged and audited (action
 * loyalty.reconcile_mismatch); nothing is repaired automatically.
 */
class ReconcileLoyaltyJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    /** @return array{accounts: int, mismatches: int} */
    public function handle(LoyaltyLedgerService $ledger, AuditService $audit): array
    {
        $accounts = 0;
        $mismatches = 0;
        LoyaltyAccount::acrossTenants()->orderBy('id')->chunkById(500, function ($chunk) use ($ledger, $audit, &$accounts, &$mismatches): void {
            foreach ($chunk as $account) {
                $accounts++;
                $problems = $ledger->reconcile($account);
                if ($problems !== []) {
                    $mismatches++;
                    Log::error('loyalty.reconcile_mismatch', ['account_id' => $account->id, 'tenant_id' => $account->tenant_id, 'problems' => $problems]);
                    $tenant = Tenant::query()->find($account->tenant_id);
                    if ($tenant !== null) {
                        app(TenantContext::class)->run($tenant, fn () => $audit->record('loyalty.reconcile_mismatch', $account, ['problems' => array_slice($problems, 0, 10)]));
                    }
                }
            }
        });

        return ['accounts' => $accounts, 'mismatches' => $mismatches];
    }
}
