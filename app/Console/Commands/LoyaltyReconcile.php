<?php

namespace App\Console\Commands;

use App\Jobs\Loyalty\ReconcileLoyaltyJob;
use App\Services\Audit\AuditService;
use App\Services\Loyalty\LoyaltyLedgerService;
use Illuminate\Console\Command;

/** Run the loyalty reconciliation now (ADR-0020 §19); exits 1 when any account disagrees. */
class LoyaltyReconcile extends Command
{
    protected $signature = 'loyalty:reconcile';

    protected $description = 'Check every loyalty account: balance, ledger, lots and allocations agree';

    public function handle(LoyaltyLedgerService $ledger, AuditService $audit): int
    {
        $result = (new ReconcileLoyaltyJob)->handle($ledger, $audit);
        $this->info("Checked {$result['accounts']} accounts; {$result['mismatches']} with differences.");

        return $result['mismatches'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
