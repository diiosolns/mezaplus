<?php

namespace Tests\Feature\Database;

use App\Models\Platform\PlatformSetting;
use App\Models\User;
use App\Services\Platform\PlatformSettingsService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ProductionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaAndSeedingTest extends TestCase
{
    use RefreshDatabase;

    public function test_tables_use_innodb_and_utf8mb4(): void
    {
        $this->assertContains(DB::getDriverName(), ['mysql', 'mariadb'], 'Tests must run on MySQL/MariaDB.');

        $rows = DB::select('SELECT TABLE_NAME, ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()');
        $this->assertNotEmpty($rows);

        foreach ($rows as $row) {
            $this->assertSame('InnoDB', $row->ENGINE, $row->TABLE_NAME);
            $this->assertStringStartsWith('utf8mb4', $row->TABLE_COLLATION, $row->TABLE_NAME);
        }
    }

    public function test_users_table_matches_srs_identity_fields(): void
    {
        foreach (['id', 'public_id', 'name', 'email', 'phone', 'password', 'status', 'email_verified_at', 'phone_verified_at', 'last_login_at', 'locale', 'theme'] as $column) {
            $this->assertTrue(Schema::hasColumn('users', $column), "users.$column missing");
        }

        $indexes = collect(Schema::getIndexes('users'))->keyBy('name');
        $this->assertTrue($indexes['users_public_id_uq']['unique']);
        $this->assertTrue($indexes['users_email_uq']['unique']);
        $this->assertTrue($indexes['users_phone_uq']['unique']);
    }

    public function test_infrastructure_tables_exist(): void
    {
        foreach (['sessions', 'password_reset_tokens', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'platform_settings', 'contact_inquiries'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "$table missing");
        }
    }

    public function test_public_ids_are_ulids_and_unique(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();

        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $a->public_id);
        $this->assertNotSame($a->public_id, $b->public_id);
        $this->assertSame($a->public_id, $a->getRouteKey());
    }

    public function test_timestamps_are_stored_in_utc(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $offset = DB::selectOne('SELECT TIMEDIFF(NOW(), UTC_TIMESTAMP()) AS d')->d;
        $this->assertSame('00:00:00', $offset);
    }

    public function test_seeding_is_idempotent_and_creates_no_users(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(ProductionSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 0);
        $this->assertSame(2, PlatformSetting::count());
    }

    public function test_seeding_does_not_overwrite_operator_changes(): void
    {
        $this->seed(ProductionSeeder::class);
        app(PlatformSettingsService::class)->set(PlatformSettingsService::CONTACT_EMAIL, 'changed@example.com');

        $this->seed(ProductionSeeder::class);

        $this->assertSame('changed@example.com', app(PlatformSettingsService::class)->contactDetails()->email);
    }
}
