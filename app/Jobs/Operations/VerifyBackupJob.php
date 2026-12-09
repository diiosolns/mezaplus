<?php

namespace App\Jobs\Operations;

use App\Services\Operations\BackupService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Weekly restore check (SRS §12 "restoration tests", ADR-0022 §2): restores the newest backup
 * into the separate verify database and compares it. Fails (and shows on Platform → Health)
 * when anything differs. Runs only when BACKUP_VERIFY_DATABASE is set.
 */
class VerifyBackupJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public int $uniqueFor = 3600;

    public function handle(BackupService $backups): void
    {
        $result = $backups->verify();
        Log::info('backup.verified', ['backup' => $result['backup'], 'ok' => $result['ok'], 'tables' => $result['tables'], 'rows' => $result['rows']]);
        if (! $result['ok']) {
            throw new RuntimeException('Restore check of '.$result['backup'].' failed: '.implode('; ', array_slice($result['problems'], 0, 5)));
        }
    }
}
