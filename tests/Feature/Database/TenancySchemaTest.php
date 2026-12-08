<?php

namespace Tests\Feature\Database;

use App\Models\Audit\ActivityLog;
use App\Services\Audit\AuditService;
use Database\Seeders\ProductionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** SRS §07.1–07.4, §07.8 table names/fields, keys and constraints introduced in Phase 02. */
class TenancySchemaTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function srsTables(): array
    {
        return [
            'tenants' => ['tenants', ['id', 'public_id', 'name', 'slug', 'business_type', 'status', 'timezone', 'currency', 'locale', 'activated_at', 'suspended_at']],
            'tenant_settings' => ['tenant_settings', ['id', 'tenant_id', 'setting_key', 'setting_value']],
            'tenant_memberships' => ['tenant_memberships', ['id', 'tenant_id', 'user_id', 'is_owner', 'status', 'joined_at']],
            'platform_user_roles' => ['platform_user_roles', ['id', 'user_id', 'role_id']],
            'roles' => ['roles', ['id', 'tenant_id', 'name', 'code', 'scope', 'is_system']],
            'permissions' => ['permissions', ['id', 'code', 'name', 'module', 'scope']],
            'role_permissions' => ['role_permissions', ['id', 'role_id', 'permission_id']],
            'membership_roles' => ['membership_roles', ['id', 'tenant_id', 'membership_id', 'role_id']],
            'branches' => ['branches', ['tenant_id', 'name', 'slug', 'address', 'latitude', 'longitude', 'phone', 'status']],
            'menus' => ['menus', ['id', 'tenant_id', 'public_id', 'name', 'slug', 'description', 'status', 'sort_order', 'published_at']],
            'activity_logs' => ['activity_logs', ['tenant_id', 'actor_type', 'actor_id', 'action', 'subject_type', 'subject_id', 'metadata', 'occurred_at']],
        ];
    }

    #[DataProvider('srsTables')]
    public function test_srs_tables_have_their_principal_fields(string $table, array $columns): void
    {
        foreach ($columns as $column) {
            $this->assertTrue(Schema::hasColumn($table, $column), "{$table}.{$column} missing");
        }
    }

    public function test_tenant_aware_unique_keys_and_composite_foreign_keys_exist(): void
    {
        $unique = fn (string $table) => collect(Schema::getIndexes($table))->where('unique', true)->pluck('columns', 'name');

        $this->assertSame(['slug'], $unique('tenants')['tenants_slug_uq']);
        $this->assertSame(['public_id'], $unique('tenants')['tenants_public_id_uq']);
        $this->assertSame(['tenant_id', 'user_id'], $unique('tenant_memberships')['tenant_memberships_tenant_user_uq']);
        $this->assertSame(['tenant_id', 'id'], $unique('tenant_memberships')['tenant_memberships_tenant_id_uq']);
        $this->assertSame(['tenant_id', 'slug'], $unique('branches')['branches_tenant_slug_uq']);
        $this->assertSame(['tenant_id', 'id'], $unique('branches')['branches_tenant_id_uq']);
        $this->assertSame(['tenant_id', 'slug'], $unique('menus')['menus_tenant_slug_uq']);
        $this->assertSame(['tenant_id', 'setting_key'], $unique('tenant_settings')['tenant_settings_key_uq']);

        $fk = collect(Schema::getForeignKeys('membership_roles'))->firstWhere('name', 'membership_roles_membership_fk');
        $this->assertSame(['tenant_id', 'membership_id'], $fk['columns']);
        $this->assertSame(['tenant_id', 'id'], $fk['foreign_columns']);
        $this->assertSame('tenant_memberships', $fk['foreign_table']);
    }

    public function test_index_names_are_short(): void
    {
        foreach (['tenants', 'tenant_settings', 'tenant_memberships', 'roles', 'permissions', 'role_permissions', 'membership_roles', 'platform_user_roles', 'branches', 'menus', 'activity_logs'] as $table) {
            foreach (Schema::getIndexes($table) as $index) {
                $this->assertLessThanOrEqual(40, strlen($index['name']), $index['name']);
            }
            foreach (Schema::getForeignKeys($table) as $fk) {
                $this->assertLessThanOrEqual(40, strlen($fk['name']), $fk['name']);
            }
        }
    }

    public function test_system_role_codes_are_unique_even_without_tenant(): void
    {
        $this->seedAccessCatalog();

        $this->expectException(QueryException::class);

        DB::table('roles')->insert(['tenant_id' => null, 'name' => 'Dup', 'code' => 'owner', 'scope' => 'tenant', 'is_system' => true]);
    }

    public function test_access_catalogue_seeding_is_idempotent(): void
    {
        $this->seed(ProductionSeeder::class);
        $counts = fn () => [DB::table('permissions')->count(), DB::table('roles')->count(), DB::table('role_permissions')->count()];
        $first = $counts();
        $this->seed(ProductionSeeder::class);

        $this->assertSame($first, $counts());
        $this->assertSame(19 + 48, $first[0]); // 13 + 6 platform codes (ADR-0021) and 47 tenant codes (SRS §08, ADR-0013/0014) + visits.record (ADR-0019)
        $this->assertSame(3 + 9, $first[1]);
    }

    public function test_billing_catalogue_seeding_is_idempotent_and_keeps_platform_edits(): void
    {
        $this->seed(ProductionSeeder::class);
        $counts = fn () => [DB::table('subscription_plans')->count(), DB::table('features')->count(), DB::table('plan_features')->count(), DB::table('subscription_plan_prices')->count()];
        $first = $counts();

        $this->assertSame([3, 13, 39, 3], $first); // SRS §11.3 proposed plans (ADR-0014)
        $this->assertSame('20000.00', DB::table('subscription_plan_prices')->join('subscription_plans', 'subscription_plans.id', '=', 'subscription_plan_prices.plan_id')
            ->where('subscription_plans.code', 'starter')->value('price'));

        // A price edited by the platform owner survives a re-seed.
        $starter = DB::table('subscription_plans')->where('code', 'starter')->value('id');
        DB::table('subscription_plan_prices')->where('plan_id', $starter)->update(['price' => '25000.00']);
        $this->seed(ProductionSeeder::class);

        $this->assertSame($first, $counts());
        $this->assertSame('25000.00', DB::table('subscription_plan_prices')->where('plan_id', $starter)->value('price'));
    }

    public function test_activity_logs_are_append_only(): void
    {
        $log = app(AuditService::class)->record('test.action', null, ['password' => 'secret-value', 'nested' => ['token' => 'x', 'ok' => 1]]);

        $this->assertSame(['nested' => ['ok' => 1]], $log->fresh()->metadata);
        $this->assertSame('system', $log->actor_type);

        try {
            $log->forceFill(['action' => 'tampered'])->save();
            $this->fail('update must be refused');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        ActivityLog::query()->findOrFail($log->id)->delete();
    }
}
