<?php

namespace Tests\Feature\Operations;

use App\Jobs\Operations\DatabaseBackupJob;
use App\Models\Platform\ScheduledTaskRun;
use App\Services\Operations\BackupService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

/**
 * Backups and the restore check (SRS §12 Reliability, §13 DatabaseBackupJob, §14 "backup
 * restoration"; ADR-0022 §2) on the real database engine: committed data, a restore into a
 * separate database, row counts, generated columns and checksums compared.
 */
class BackupTest extends TestCase
{
    use DatabaseTruncation;

    private string $dir;

    private string $mediaRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/mezaplus-backup-test-'.bin2hex(random_bytes(4));
        $this->mediaRoot = $this->dir.'-media';
        config([
            'backup.path' => $this->dir,
            'backup.verify_database' => env('BACKUP_VERIFY_DATABASE', 'mezaplus_backup_verify'),
            'filesystems.disks.local.root' => $this->mediaRoot,
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        File::deleteDirectory($this->mediaRoot);
        parent::tearDown();
    }

    /** @return array{tenant: mixed} */
    private function data(): array
    {
        $r = $this->registerTenant(['restaurant_name' => 'Backup Bistro', 'slug' => 'backup-bistro']);
        DB::table('sessions')->insert(['id' => str_repeat('s', 40), 'payload' => 'x', 'last_activity' => time()]);
        // Text with quotes, a line break, emoji and Swahili, and a media file.
        DB::table('platform_settings')->updateOrInsert(['setting_key' => 'backup.test'], ['setting_value' => json_encode("Karibu \"Mama\"'s\nline ☕ ñ"), 'updated_at' => now(), 'created_at' => now()]);
        File::ensureDirectoryExists($this->mediaRoot.'/tenants/'.$r->tenant->public_id.'/media');
        File::put($this->mediaRoot.'/tenants/'.$r->tenant->public_id.'/media/logo.webp', 'fake-image-bytes');
        File::ensureDirectoryExists($this->mediaRoot.'/exports/1');
        File::put($this->mediaRoot.'/exports/1/report.csv', 'not backed up');

        return ['tenant' => $r->tenant];
    }

    private function verifyDatabaseAvailable(): void
    {
        try {
            DB::statement('SELECT 1 FROM information_schema.schemata WHERE schema_name = ?', [config('backup.verify_database')]);
            $exists = DB::selectOne('SELECT COUNT(*) AS c FROM information_schema.schemata WHERE schema_name = ?', [config('backup.verify_database')])->c;
        } catch (\Throwable) {
            $exists = 0;
        }
        if ((int) $exists === 0) {
            $this->markTestSkipped('The verify database '.config('backup.verify_database').' does not exist (CI creates it).');
        }
    }

    public function test_the_php_export_is_restored_with_the_same_rows_and_media(): void
    {
        $this->verifyDatabaseAvailable();
        config(['backup.method' => 'php']);
        $data = $this->data();

        $manifest = app(BackupService::class)->run();

        $this->assertSame('php', $manifest['method']);
        $this->assertTrue($manifest['counts_exact']);
        $this->assertGreaterThan(40, count($manifest['tables']));
        $this->assertSame(1, $manifest['tables']['tenants']);
        $this->assertArrayHasKey('database.sql.gz', $manifest['files']);
        $this->assertArrayHasKey('media.zip', $manifest['files']);
        $folder = $this->dir.'/'.$manifest['name'];
        $this->assertSame('0600', substr(sprintf('%o', fileperms($folder.'/database.sql.gz')), -4));
        $this->assertFileDoesNotExist($folder.'/.incomplete');

        $zip = new \ZipArchive;
        $zip->open($folder.'/media.zip');
        $this->assertSame('fake-image-bytes', $zip->getFromName('tenants/'.$data['tenant']->public_id.'/media/logo.webp'));
        $this->assertFalse($zip->getFromName('exports/1/report.csv'));
        $zip->close();

        $result = app(BackupService::class)->verify();
        $this->assertTrue($result['ok'], implode("\n", $result['problems']));
        $this->assertSame(count($manifest['tables']), $result['tables']);
        // Sessions are saved without rows; everything else matches.
        $this->assertSame(array_sum($manifest['tables']) - $manifest['tables']['sessions'] - $manifest['tables']['jobs'] - $manifest['tables']['cache'], $result['rows']);
        // The verify database is left empty.
        $left = DB::selectOne('SELECT COUNT(*) AS c FROM information_schema.tables WHERE table_schema = ?', [config('backup.verify_database')])->c;
        $this->assertSame(0, (int) $left);
    }

    public function test_restored_values_and_generated_columns_are_identical(): void
    {
        $this->verifyDatabaseAvailable();
        config(['backup.method' => 'php']);
        $this->data();
        $manifest = app(BackupService::class)->run();

        $service = app(BackupService::class);
        $config = DB::connection()->getConfig();
        $config['database'] = config('backup.verify_database');
        config(['database.connections.restore_probe' => $config]);
        $probe = DB::connection('restore_probe');
        try {
            $service->restoreInto($probe, $this->dir.'/'.$manifest['name'].'/database.sql.gz');
            $this->assertSame(
                DB::table('platform_settings')->where('setting_key', 'backup.test')->value('setting_value'),
                $probe->table('platform_settings')->where('setting_key', 'backup.test')->value('setting_value'));
            $this->assertEquals(
                DB::table('roles')->orderBy('id')->pluck('tenant_key')->all(),
                $probe->table('roles')->orderBy('id')->pluck('tenant_key')->all());
            $this->assertEquals(
                DB::table('branches')->orderBy('id')->get(['id', 'tenant_id', 'name', 'is_primary'])->toArray(),
                $probe->table('branches')->orderBy('id')->get(['id', 'tenant_id', 'name', 'is_primary'])->toArray());
            $this->assertSame(0, $probe->table('sessions')->count());
        } finally {
            $probe->statement('SET FOREIGN_KEY_CHECKS=0');
            foreach ($probe->select('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = ?', [config('backup.verify_database')]) as $t) {
                $probe->statement('DROP TABLE `'.$t->t.'`');
            }
            DB::purge('restore_probe');
        }
    }

    public function test_mysqldump_backups_restore_when_the_host_allows_it(): void
    {
        $this->verifyDatabaseAvailable();
        config(['backup.method' => 'auto']);
        if (app(BackupService::class)->method() !== 'mysqldump') {
            $this->markTestSkipped('mysqldump is not available here.');
        }
        $this->data();
        $manifest = app(BackupService::class)->run();
        $this->assertSame('mysqldump', $manifest['method']);
        $this->assertStringNotContainsString((string) config('database.connections.mysql.password'),
            (string) gzdecode((string) file_get_contents($this->dir.'/'.$manifest['name'].'/database.sql.gz')) ?: 'x');

        $result = app(BackupService::class)->verify();
        $this->assertTrue($result['ok'], implode("\n", $result['problems']));
    }

    public function test_a_damaged_or_altered_backup_fails_the_check(): void
    {
        $this->verifyDatabaseAvailable();
        config(['backup.method' => 'php']);
        $this->data();
        $manifest = app(BackupService::class)->run();
        $file = $this->dir.'/'.$manifest['name'].'/manifest.json';
        $changed = json_decode((string) file_get_contents($file), true);
        $changed['tables']['tenants'] = 2;
        $changed['files']['database.sql.gz']['sha256'] = str_repeat('0', 64);
        file_put_contents($file, json_encode($changed));

        $result = app(BackupService::class)->verify();
        $this->assertFalse($result['ok']);
        $this->assertContains('tenants: 1 rows restored, 2 expected', $result['problems']);
        $this->assertContains('database.sql.gz: missing or checksum differs', $result['problems']);
        $this->assertSame(1, Artisan::call('backup:verify'));
    }

    public function test_the_check_never_restores_into_the_application_database(): void
    {
        config(['backup.verify_database' => DB::connection()->getDatabaseName()]);
        $this->expectException(RuntimeException::class);
        app(BackupService::class)->verify();
    }

    public function test_old_backups_are_pruned_but_the_newest_are_kept(): void
    {
        foreach (['20250101-014000', '20250102-014000', '20250103-014000', '20250104-014000', now()->utc()->format('Ymd').'-014000'] as $name) {
            File::ensureDirectoryExists($this->dir.'/'.$name);
            File::put($this->dir.'/'.$name.'/manifest.json', json_encode(['name' => $name, 'created_at' => now()->toIso8601String(), 'tables' => [], 'files' => [], 'method' => 'php']));
        }
        File::ensureDirectoryExists($this->dir.'/20250105-000000');
        touch($this->dir.'/20250105-000000/.incomplete', time() - 2 * 86400);

        $deleted = app(BackupService::class)->prune();

        $this->assertSame(2, $deleted);
        $this->assertSame([now()->utc()->format('Ymd').'-014000', '20250104-014000', '20250103-014000'],
            array_column(app(BackupService::class)->list(), 'name'));
        $this->assertDirectoryDoesNotExist($this->dir.'/20250105-000000');
    }

    public function test_the_job_records_its_run_and_the_health_page_shows_the_backup(): void
    {
        config(['backup.method' => 'php']);
        $this->data();
        $admin = $this->platformOwner(role: 'support');

        $this->actingAs($admin)->get('/platform/health')->assertOk()->assertSee(__('No backup has been taken on this server yet. Run php artisan backup:run.'));

        dispatch_sync(new DatabaseBackupJob);
        $this->assertSame('success', ScheduledTaskRun::query()->where('task', 'backups:daily')->value('last_status'));
        $this->assertSame(0, Artisan::call('backup:list'));

        $this->actingAs($admin)->get('/platform/health')->assertOk()
            ->assertSee(__('Backups'))->assertDontSee(__('No backup has been taken on this server yet. Run php artisan backup:run.'))
            ->assertSee('backups:daily');
    }

    public function test_the_backup_folder_is_never_served(): void
    {
        $this->assertStringStartsNotWith(public_path(), (string) config('backup.path'));
        $this->assertStringStartsWith(storage_path(), (string) (require base_path('config/backup.php'))['path']);
        // The private disk's file route answers only to signed URLs; backups are not on it.
        $this->assertContains($this->get('/storage/backups/')->status(), [403, 404]);
    }
}
