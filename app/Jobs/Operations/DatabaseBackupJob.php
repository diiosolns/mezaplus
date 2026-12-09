<?php

namespace App\Jobs\Operations;

use App\Services\Operations\BackupService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Daily database and media backup (SRS §13 DatabaseBackupJob, ADR-0022 §2). Scheduled on the
 * sync connection so it runs inside `schedule:run` rather than the short-lived queue worker
 * (which stops after 40 seconds on shared hosting); the heartbeat still records it.
 */
class DatabaseBackupJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public int $uniqueFor = 3600;

    public function handle(BackupService $backups): void
    {
        $manifest = $backups->run();
        Log::info('backup.completed', ['name' => $manifest['name'], 'method' => $manifest['method'], 'seconds' => $manifest['seconds'],
            'tables' => count($manifest['tables']), 'bytes' => array_sum(array_column($manifest['files'], 'bytes'))]);
    }
}
