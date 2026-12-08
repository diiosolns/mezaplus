<?php

namespace App\Console\Commands;

use App\Services\Operations\BackupService;
use Illuminate\Console\Command;

/** Take a database and media backup now (ADR-0022 §2), e.g. before `php artisan migrate --force`. */
class BackupRun extends Command
{
    protected $signature = 'backup:run';

    protected $description = 'Back up the database and uploaded media into the backup folder';

    public function handle(BackupService $backups): int
    {
        $manifest = $backups->run();
        $bytes = array_sum(array_column($manifest['files'], 'bytes'));
        $this->info(sprintf('Backup %s: %d tables, %d rows, %s, %.1f MB in %.1f s.', $manifest['name'], count($manifest['tables']),
            array_sum($manifest['tables']), $manifest['method'], $bytes / 1048576, $manifest['seconds']));

        return self::SUCCESS;
    }
}
