<?php

namespace App\Services\Operations;

use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Finder\Finder;
use Throwable;

/**
 * Database and media backups (SRS §12 Reliability, §13 DatabaseBackupJob; ADR-0022 §2).
 *
 * - The database is exported with mysqldump (--single-transaction) when the host allows it,
 *   otherwise with a built-in PHP export inside one consistent-snapshot transaction. Temporary
 *   tables (sessions, cache, jobs) are saved without rows.
 * - Uploaded media (tenants/{id}/media) is archived; report exports (24-hour files) are not.
 * - manifest.json records the row count of every table and the SHA-256 of every file, so a
 *   restore can be checked (verify()) and a damaged file noticed.
 * - Old backups are pruned after keep_days, keeping at least keep_min.
 */
class BackupService
{
    /** @return array<string, mixed> the manifest */
    public function run(): array
    {
        $root = $this->root();
        File::ensureDirectoryExists($root, 0700);
        $name = now()->utc()->format('Ymd-His');
        $dir = $root.DIRECTORY_SEPARATOR.$name;
        if (is_dir($dir)) {
            throw new RuntimeException("Backup {$name} already exists.");
        }
        File::ensureDirectoryExists($dir, 0700);
        $partial = $dir.DIRECTORY_SEPARATOR.'.incomplete';
        touch($partial);

        try {
            $started = microtime(true);
            $counts = $this->rowCounts();
            $method = $this->method();
            $dbFile = $dir.DIRECTORY_SEPARATOR.'database.sql.gz';
            $method === 'mysqldump' ? $this->dumpWithMysqldump($dbFile) : $this->dumpWithPhp($dbFile, $counts);
            $media = $this->archiveMedia($dir);

            $files = [];
            foreach (array_filter([$dbFile, $media]) as $file) {
                $files[basename($file)] = ['bytes' => filesize($file), 'sha256' => hash_file('sha256', $file)];
            }
            $manifest = [
                'name' => $name,
                'created_at' => now()->utc()->toIso8601String(),
                'app' => config('app.name'),
                'database' => (string) $this->connection()->getDatabaseName(),
                'driver' => $this->connection()->getDriverName(),
                'server_version' => (string) $this->connection()->selectOne('select version() as v')->v,
                'method' => $method,
                'counts_exact' => $method === 'php',
                'structure_only' => config('backup.structure_only'),
                'tables' => $counts,
                'files' => $files,
                'seconds' => round(microtime(true) - $started, 1),
            ];
            File::put($dir.DIRECTORY_SEPARATOR.'manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            @chmod($dir.DIRECTORY_SEPARATOR.'manifest.json', 0600);
            unlink($partial);
        } catch (Throwable $e) {
            File::deleteDirectory($dir);

            throw $e;
        }
        $this->prune();

        return $manifest;
    }

    /**
     * Restores a backup's database into the empty verify database, compares every table's row
     * count with the manifest, checks the file checksums, then empties the verify database.
     *
     * @return array{backup: string, ok: bool, tables: int, rows: int, problems: list<string>, notes: list<string>, seconds: float}
     */
    public function verify(?string $name = null): array
    {
        $target = (string) config('backup.verify_database');
        if ($target === '') {
            throw new RuntimeException('BACKUP_VERIFY_DATABASE is not set.');
        }
        $main = $this->connection();
        if ($target === $main->getDatabaseName()) {
            throw new RuntimeException('The verify database must not be the application database.');
        }
        $backup = $name === null ? ($this->list()[0] ?? null) : $this->find($name);
        if ($backup === null) {
            throw new RuntimeException('No backup found.');
        }
        $started = microtime(true);
        $problems = [];
        $notes = [];
        foreach ($backup['manifest']['files'] as $file => $meta) {
            $path = $backup['path'].DIRECTORY_SEPARATOR.$file;
            if (! is_file($path) || hash_file('sha256', $path) !== $meta['sha256']) {
                $problems[] = "{$file}: missing or checksum differs";
            }
        }

        $connection = $this->verifyConnection($target);
        $this->emptyDatabase($connection);
        try {
            $this->restoreInto($connection, $backup['path'].DIRECTORY_SEPARATOR.'database.sql.gz');
            $restored = $this->rowCounts($connection);
            $structureOnly = (array) ($backup['manifest']['structure_only'] ?? []);
            $exact = (bool) ($backup['manifest']['counts_exact'] ?? false);
            foreach ($backup['manifest']['tables'] as $table => $expected) {
                if (! array_key_exists($table, $restored)) {
                    $problems[] = "{$table}: missing after restore";

                    continue;
                }
                $want = in_array($table, $structureOnly, true) ? 0 : (int) $expected;
                if ($restored[$table] !== $want) {
                    $message = "{$table}: {$restored[$table]} rows restored, {$want} expected";
                    if (! $exact && in_array($table, (array) config('backup.volatile'), true)) {
                        $notes[] = $message.' (changed while the backup ran)';
                    } else {
                        $problems[] = $message;
                    }
                }
            }
            $migrations = (int) $connection->table('migrations')->count();
            $notes[] = "{$migrations} migrations recorded in the restored copy";
        } finally {
            $this->emptyDatabase($connection);
            DB::purge('backup_verify');
        }

        return [
            'backup' => $backup['name'], 'ok' => $problems === [], 'tables' => count($restored),
            'rows' => array_sum($restored), 'problems' => $problems, 'notes' => $notes,
            'seconds' => round(microtime(true) - $started, 1),
        ];
    }

    /**
     * Newest first. Incomplete folders (a run that crashed) are skipped.
     *
     * @return list<array{name: string, path: string, manifest: array<string, mixed>, bytes: int}>
     */
    public function list(): array
    {
        $root = $this->root();
        if (! is_dir($root)) {
            return [];
        }
        $out = [];
        foreach (glob($root.DIRECTORY_SEPARATOR.'*', GLOB_ONLYDIR) ?: [] as $dir) {
            $manifestFile = $dir.DIRECTORY_SEPARATOR.'manifest.json';
            if (! is_file($manifestFile) || is_file($dir.DIRECTORY_SEPARATOR.'.incomplete')) {
                continue;
            }
            $manifest = json_decode((string) file_get_contents($manifestFile), true);
            if (! is_array($manifest)) {
                continue;
            }
            $bytes = array_sum(array_map(fn ($f) => (int) $f['bytes'], (array) ($manifest['files'] ?? [])));
            $out[] = ['name' => basename($dir), 'path' => $dir, 'manifest' => $manifest, 'bytes' => $bytes];
        }
        usort($out, fn ($a, $b) => strcmp($b['name'], $a['name']));

        return $out;
    }

    /** @return array{name: string, path: string, manifest: array<string, mixed>, bytes: int}|null */
    public function find(string $name): ?array
    {
        foreach ($this->list() as $backup) {
            if ($backup['name'] === $name) {
                return $backup;
            }
        }

        return null;
    }

    /** Health summary: the newest backup and whether it is too old. */
    public function status(): array
    {
        $latest = $this->list()[0] ?? null;
        $at = $latest !== null ? Carbon::parse($latest['manifest']['created_at']) : null;

        return [
            'latest' => $latest,
            'at' => $at,
            'stale' => $at === null || $at->lt(now()->subHours((int) config('backup.stale_after_hours', 26))),
            'count' => count($this->list()),
            'verify_configured' => (string) config('backup.verify_database') !== '',
        ];
    }

    public function prune(): int
    {
        $keepMin = max(1, (int) config('backup.keep_min', 3));
        $cutoff = now()->utc()->subDays((int) config('backup.keep_days', 14))->format('Ymd-His');
        $deleted = 0;
        foreach (array_slice($this->list(), $keepMin) as $backup) {
            if ($backup['name'] < $cutoff) {
                File::deleteDirectory($backup['path']);
                $deleted++;
            }
        }
        // A crashed run leaves an .incomplete folder: remove those older than a day.
        foreach (glob($this->root().DIRECTORY_SEPARATOR.'*'.DIRECTORY_SEPARATOR.'.incomplete') ?: [] as $marker) {
            if (filemtime($marker) < time() - 86400) {
                File::deleteDirectory(dirname($marker));
            }
        }

        return $deleted;
    }

    public function method(): string
    {
        $configured = (string) config('backup.method', 'auto');
        if ($configured === 'php') {
            return 'php';
        }
        $available = $this->mysqldumpAvailable();
        if ($configured === 'mysqldump' && ! $available) {
            throw new RuntimeException('mysqldump is not available on this host (BACKUP_METHOD=mysqldump).');
        }

        return $available ? 'mysqldump' : 'php';
    }

    private function mysqldumpAvailable(): bool
    {
        if (! function_exists('proc_open') || in_array('proc_open', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)) {
            return false;
        }
        $binary = (string) config('backup.mysqldump_path', 'mysqldump');
        $process = @proc_open([$binary, '--version'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            return false;
        }
        $this->mysqldumpVersion = (string) stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);

        return proc_close($process) === 0;
    }

    private string $mysqldumpVersion = '';

    /**
     * Options only Oracle MySQL's mysqldump (8.0+) knows: no histogram query (fails against
     * MariaDB servers) and no GTID statement (needs SUPER on restore).
     *
     * @return list<string>
     */
    private function mysqlClientOptions(): array
    {
        if ($this->mysqldumpVersion === '') {
            $this->mysqldumpAvailable();
        }
        if (stripos($this->mysqldumpVersion, 'mariadb') !== false || preg_match('/(?:Ver|Distrib) ([0-9]+)\./', $this->mysqldumpVersion, $m) !== 1 || (int) $m[1] < 8) {
            return [];
        }

        return ['--column-statistics=0', '--set-gtid-purged=OFF'];
    }

    private function root(): string
    {
        return rtrim((string) config('backup.path'), DIRECTORY_SEPARATOR);
    }

    private function connection(): Connection
    {
        return DB::connection();
    }

    /** @return list<string> */
    private function tables(?Connection $connection = null): array
    {
        $connection ??= $this->connection();
        $rows = $connection->select("select table_name as t from information_schema.tables where table_schema = ? and table_type = 'BASE TABLE' order by table_name", [$connection->getDatabaseName()]);

        return array_map(fn ($r) => (string) $r->t, $rows);
    }

    /** @return array<string, int> */
    private function rowCounts(?Connection $connection = null): array
    {
        $connection ??= $this->connection();
        $counts = [];
        foreach ($this->tables($connection) as $table) {
            $counts[$table] = (int) $connection->table($table)->count();
        }

        return $counts;
    }

    private function dumpWithMysqldump(string $file): void
    {
        $config = $this->connection()->getConfig();
        $database = (string) $config['database'];
        $defaults = tempnam(sys_get_temp_dir(), 'mzb');
        chmod($defaults, 0600);
        $lines = ['[client]', 'user='.$this->ini((string) $config['username']), 'password='.$this->ini((string) ($config['password'] ?? ''))];
        if (! empty($config['unix_socket'])) {
            $lines[] = 'socket='.$this->ini((string) $config['unix_socket']);
        } else {
            $lines[] = 'host='.$this->ini((string) $config['host']);
            $lines[] = 'port='.(int) ($config['port'] ?? 3306);
        }
        file_put_contents($defaults, implode("\n", $lines)."\n");
        $gz = gzopen($file, 'wb6');
        @chmod($file, 0600);
        try {
            $binary = (string) config('backup.mysqldump_path', 'mysqldump');
            $common = [$binary, '--defaults-extra-file='.$defaults, '--single-transaction', '--quick', '--skip-lock-tables',
                '--no-tablespaces', '--hex-blob', '--default-character-set=utf8mb4', '--skip-triggers', '--skip-comments', '--skip-add-locks', ...$this->mysqlClientOptions()];
            $structureOnly = array_values(array_intersect((array) config('backup.structure_only'), $this->tables()));
            $ignore = array_map(fn ($t) => '--ignore-table='.$database.'.'.$t, $structureOnly);
            $this->pipe(array_merge($common, $ignore, [$database]), $gz);
            if ($structureOnly !== []) {
                $this->pipe(array_merge($common, ['--no-data', $database], $structureOnly), $gz);
            }
        } finally {
            gzclose($gz);
            @unlink($defaults);
        }
    }

    /** @param list<string> $command */
    private function pipe(array $command, $gz): void
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            throw new RuntimeException('mysqldump could not be started.');
        }
        while (! feof($pipes[1])) {
            $chunk = fread($pipes[1], 1 << 20);
            if ($chunk !== false && $chunk !== '') {
                gzwrite($gz, $chunk);
            }
        }
        $error = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        if ($code !== 0) {
            // The password never appears here: it is passed in a 0600 file, not the command line.
            throw new RuntimeException('mysqldump failed ('.$code.'): '.mb_substr(trim($error), 0, 300));
        }
    }

    private function ini(string $value): string
    {
        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
    }

    /**
     * Built-in export: one consistent snapshot, CREATE TABLE as the server reports it, rows in
     * primary-key order as multi-row INSERTs (generated columns left for the server to compute).
     *
     * @param  array<string, int>  $counts  replaced with the counts seen inside the snapshot
     */
    private function dumpWithPhp(string $file, array &$counts): void
    {
        $db = $this->connection();
        $pdo = $db->getPdo();
        $gz = gzopen($file, 'wb6');
        @chmod($file, 0600);
        $structureOnly = (array) config('backup.structure_only');
        try {
            $db->statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $db->unprepared('START TRANSACTION WITH CONSISTENT SNAPSHOT');
            gzwrite($gz, "-- MezaPlus backup (PHP export)\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\nSET TIME_ZONE='+00:00';\n");
            $db->unprepared("SET TIME_ZONE='+00:00'");
            $counts = [];
            foreach ($this->tables() as $table) {
                $create = (array) $db->selectOne('SHOW CREATE TABLE `'.str_replace('`', '``', $table).'`');
                $ddl = (string) ($create['Create Table'] ?? array_values($create)[1]);
                gzwrite($gz, "\nDROP TABLE IF EXISTS `{$table}`;\n{$ddl};\n");
                $counts[$table] = 0;
                if (in_array($table, $structureOnly, true)) {
                    $counts[$table] = (int) $db->table($table)->count();

                    continue;
                }
                $columns = array_map(fn ($c) => (string) $c->c, $db->select(
                    "select column_name as c from information_schema.columns where table_schema = ? and table_name = ? and extra not like '%GENERATED%' order by ordinal_position",
                    [$db->getDatabaseName(), $table]));
                $list = '`'.implode('`,`', $columns).'`';
                $keys = array_map(fn ($c) => (string) $c->c, $db->select(
                    "select column_name as c from information_schema.key_column_usage where table_schema = ? and table_name = ? and constraint_name = 'PRIMARY' order by ordinal_position",
                    [$db->getDatabaseName(), $table]));
                $order = $keys === [] ? '' : ' ORDER BY `'.implode('`,`', $keys).'`';
                $statement = $pdo->prepare('SELECT '.$list.' FROM `'.$table.'`'.$order);
                $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
                $statement->execute();
                $batch = [];
                $bytes = 0;
                while (($row = $statement->fetch(\PDO::FETCH_NUM)) !== false) {
                    $values = array_map(fn ($v) => $v === null ? 'NULL' : $this->quote($pdo, $v), $row);
                    $tuple = '('.implode(',', $values).')';
                    $batch[] = $tuple;
                    $bytes += strlen($tuple);
                    $counts[$table]++;
                    if ($bytes > 500000 || count($batch) >= 500) {
                        gzwrite($gz, 'INSERT INTO `'.$table.'` ('.$list.') VALUES '.implode(',', $batch).";\n");
                        $batch = [];
                        $bytes = 0;
                    }
                }
                $statement->closeCursor();
                $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
                if ($batch !== []) {
                    gzwrite($gz, 'INSERT INTO `'.$table.'` ('.$list.') VALUES '.implode(',', $batch).";\n");
                }
            }
            gzwrite($gz, "\nSET FOREIGN_KEY_CHECKS=1;\nSET UNIQUE_CHECKS=1;\n");
        } finally {
            $db->unprepared('COMMIT');
            gzclose($gz);
        }
    }

    private function quote(\PDO $pdo, mixed $value): string
    {
        $value = (string) $value;
        // Binary values (not valid UTF-8) are written as hex so they survive any client charset.
        if (! mb_check_encoding($value, 'UTF-8')) {
            return '0x'.bin2hex($value);
        }
        $quoted = $pdo->quote($value);

        // One statement per line: escape line breaks inside values.
        return str_replace(["\r", "\n"], ['\\r', '\\n'], $quoted);
    }

    /**
     * Media archive: every file under tenants/{id}/media on the media disk, with paths kept.
     * zip when the extension exists, otherwise tar.gz. Returns null when there is no media.
     */
    private function archiveMedia(string $dir): ?string
    {
        $disk = (string) config('media.disk', 'local');
        $root = (string) config("filesystems.disks.{$disk}.root");
        if ($root === '' || ! is_dir($root.DIRECTORY_SEPARATOR.'tenants')) {
            return null;
        }
        $files = [];
        foreach ((new Finder)->files()->in($root.DIRECTORY_SEPARATOR.'tenants')->path('#^[^/]+/media/#') as $file) {
            $files[] = $file;
        }
        if ($files === []) {
            return null;
        }
        if (class_exists(\ZipArchive::class)) {
            $target = $dir.DIRECTORY_SEPARATOR.'media.zip';
            $zip = new \ZipArchive;
            if ($zip->open($target, \ZipArchive::CREATE | \ZipArchive::EXCL) !== true) {
                throw new RuntimeException('Could not create media.zip');
            }
            foreach ($files as $file) {
                $zip->addFile($file->getPathname(), 'tenants/'.$file->getRelativePathname());
                $zip->setCompressionName('tenants/'.$file->getRelativePathname(), \ZipArchive::CM_STORE);
            }
            $zip->close();
        } else {
            $tar = $dir.DIRECTORY_SEPARATOR.'media.tar';
            $phar = new \PharData($tar);
            foreach ($files as $file) {
                $phar->addFile($file->getPathname(), 'tenants/'.$file->getRelativePathname());
            }
            $phar->compress(\Phar::GZ);
            unset($phar);
            @unlink($tar);
            $target = $tar.'.gz';
        }
        @chmod($target, 0600);

        return $target;
    }

    private function verifyConnection(string $database): Connection
    {
        $config = $this->connection()->getConfig();
        $config['database'] = $database;
        config(['database.connections.backup_verify' => $config]);
        DB::purge('backup_verify');

        return DB::connection('backup_verify');
    }

    private function emptyDatabase(Connection $connection): void
    {
        $connection->statement('SET FOREIGN_KEY_CHECKS=0');
        foreach ($this->tables($connection) as $table) {
            $connection->statement('DROP TABLE `'.str_replace('`', '``', $table).'`');
        }
        $connection->statement('SET FOREIGN_KEY_CHECKS=1');
    }

    /**
     * Replays a dump (ours or mysqldump's) statement by statement. Both write one statement
     * per line, except CREATE TABLE, which ends on a line ending with ";".
     */
    public function restoreInto(Connection $connection, string $file): void
    {
        $gz = gzopen($file, 'rb');
        if ($gz === false) {
            throw new RuntimeException("Cannot read {$file}");
        }
        $pdo = $connection->getPdo();
        $buffer = '';
        try {
            while (($line = gzgets($gz)) !== false) {
                if ($buffer === '' && (str_starts_with($line, '--') || trim($line) === '')) {
                    continue;
                }
                $buffer .= $line;
                if (str_ends_with(rtrim($line, "\r\n"), ';')) {
                    $pdo->exec($buffer);
                    $buffer = '';
                }
            }
            if (trim($buffer) !== '') {
                $pdo->exec($buffer);
            }
        } finally {
            gzclose($gz);
        }
    }
}
