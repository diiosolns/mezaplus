<?php

namespace App\Console\Commands;

use App\Services\Operations\BackupService;
use Illuminate\Console\Command;

/**
 * Restore check (ADR-0022 §2): restores a backup (default: the newest) into the separate
 * BACKUP_VERIFY_DATABASE, compares row counts and checksums, then empties it. Exit 1 on any
 * difference. It never touches the application database.
 */
class BackupVerify extends Command
{
    protected $signature = 'backup:verify {backup? : Folder name, e.g. 20261208-224000}';

    protected $description = 'Restore a backup into the verify database and compare it';

    public function handle(BackupService $backups): int
    {
        $result = $backups->verify($this->argument('backup'));
        $this->line("Backup {$result['backup']}: {$result['tables']} tables, {$result['rows']} rows restored in {$result['seconds']} s.");
        foreach ($result['notes'] as $note) {
            $this->line('  note: '.$note);
        }
        foreach ($result['problems'] as $problem) {
            $this->error('  '.$problem);
        }
        $result['ok'] ? $this->info('Restore check passed.') : $this->error('Restore check FAILED.');

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
