<?php

namespace Tests\Feature\Database;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 03 schema (SRS §07.2–07.3, ADR-0013): tenant-aware unique keys and composite
 * foreign keys keep membership branches, profiles and invitations inside one restaurant.
 */
class AccessSchemaTest extends TestCase
{
    use RefreshDatabase;

    private function foreignKey(string $table, string $name): array
    {
        $fk = collect(Schema::getForeignKeys($table))->firstWhere('name', $name);
        $this->assertNotNull($fk, "{$table}: {$name} missing");

        return $fk;
    }

    private function uniqueIndexes(string $table): array
    {
        return collect(Schema::getIndexes($table))->where('unique', true)->mapWithKeys(fn ($i) => [$i['name'] => $i['columns']])->all();
    }

    public function test_new_columns_exist(): void
    {
        foreach (['public_id', 'branch_scope', 'deactivated_at', 'deactivated_by'] as $column) {
            $this->assertTrue(Schema::hasColumn('tenant_memberships', $column), $column);
        }
        $this->assertTrue(Schema::hasColumn('roles', 'public_id'));
        foreach (['employee_number', 'job_title', 'phone', 'employment_status'] as $column) {
            $this->assertTrue(Schema::hasColumn('employee_profiles', $column), $column);
        }
        foreach (['email', 'phone', 'token_hash', 'expires_at', 'accepted_at', 'revoked_at', 'role_ids', 'branch_ids', 'pending_email'] as $column) {
            $this->assertTrue(Schema::hasColumn('employee_invitations', $column), $column);
        }
        $this->assertFalse(Schema::hasColumn('employee_invitations', 'token'), 'plain tokens are never stored');
    }

    public function test_composite_foreign_keys_bind_rows_to_one_restaurant(): void
    {
        $fk = $this->foreignKey('membership_branches', 'membership_branches_membership_fk');
        $this->assertSame(['tenant_id', 'membership_id'], $fk['columns']);
        $this->assertSame(['tenant_id', 'id'], $fk['foreign_columns']);

        $fk = $this->foreignKey('membership_branches', 'membership_branches_branch_fk');
        $this->assertSame(['tenant_id', 'branch_id'], $fk['columns']);
        $this->assertSame('branches', $fk['foreign_table']);
        $this->assertSame('restrict', strtolower($fk['on_delete']));

        $this->assertSame(['tenant_id', 'membership_id'], $this->foreignKey('employee_profiles', 'employee_profiles_membership_fk')['columns']);
        $this->assertSame(['tenant_id', 'membership_id'], $this->foreignKey('employee_invitations', 'employee_invitations_membership_fk')['columns']);
    }

    public function test_unique_keys(): void
    {
        $this->assertSame(['membership_id', 'branch_id'], $this->uniqueIndexes('membership_branches')['membership_branches_uq']);
        $this->assertSame(['tenant_id', 'employee_number'], $this->uniqueIndexes('employee_profiles')['employee_profiles_tenant_number_uq']);
        $this->assertSame(['token_hash'], $this->uniqueIndexes('employee_invitations')['employee_invitations_token_uq']);
        $this->assertSame(['tenant_id', 'pending_email'], $this->uniqueIndexes('employee_invitations')['employee_invitations_open_uq']);
        $this->assertSame(['public_id'], $this->uniqueIndexes('tenant_memberships')['tenant_memberships_public_id_uq']);
        $this->assertSame(['public_id'], $this->uniqueIndexes('roles')['roles_public_id_uq']);
    }

    public function test_a_membership_cannot_be_linked_to_another_restaurants_branch(): void
    {
        $a = $this->registerTenant();
        $b = $this->registerTenant();

        $this->expectException(QueryException::class);

        DB::table('membership_branches')->insert([
            'tenant_id' => $a->tenant->id,
            'membership_id' => $a->membership->id,
            'branch_id' => $b->branch->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_pending_email_only_counts_open_invitations(): void
    {
        $r = $this->registerTenant();
        $row = fn (array $extra) => $extra + [
            'tenant_id' => $r->tenant->id, 'public_id' => strtoupper(Str::ulid()), 'email' => 'x@example.com',
            'token_hash' => hash('sha256', Str::random(40)), 'branch_scope' => 'all', 'role_ids' => '[]', 'branch_ids' => '[]',
            'expires_at' => now()->addDay(), 'send_count' => 1, 'created_at' => now(), 'updated_at' => now(),
        ];

        DB::table('employee_invitations')->insert($row(['revoked_at' => now()]));
        DB::table('employee_invitations')->insert($row(['accepted_at' => now()]));
        DB::table('employee_invitations')->insert($row([]));
        $this->assertSame(1, DB::table('employee_invitations')->whereNotNull('pending_email')->count());

        $this->expectException(QueryException::class);
        DB::table('employee_invitations')->insert($row([]));
    }
}
