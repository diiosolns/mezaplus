<?php

namespace App\Console\Commands;

use App\Services\Operations\BackupService;
use Illuminate\Console\Command;

/** List the backups on this server, newest first (ADR-0022 §2). */
class BackupList extends Command
{
    protected $signature = 'backup:list';

    protected $description = 'List the backups kept on this server';

    public function handle(BackupService $backups): int
    {
        $rows = array_map(fn ($b) => [$b['name'], $b['manifest']['method'], count($b['manifest']['tables']),
            array_sum($b['manifest']['tables']), round($b['bytes'] / 1048576, 1).' MB', $b['path']], $backups->list());
        $this->table(['Backup (UTC)', 'Method', 'Tables', 'Rows', 'Size', 'Folder'], $rows);

        return self::SUCCESS;
    }
}
