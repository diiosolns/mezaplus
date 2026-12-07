<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Phase 03 additions to tenant_memberships (ADR-0013):
 *  - public_id: ULID used in employee URLs (backfilled for existing rows);
 *  - branch_scope: `all` or `selected` (selected → only membership_branches rows; none = no
 *    branch access). Existing memberships (owners) keep `all`;
 *  - deactivated_at / deactivated_by: who revoked access and when.
 * Additive only; existing rows are preserved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_memberships', function (Blueprint $table) {
            $table->char('public_id', 26)->nullable()->after('id');
            $table->string('branch_scope', 20)->default('all')->after('status');
            $table->timestamp('deactivated_at')->nullable()->after('joined_at');
            $table->foreignId('deactivated_by')->nullable()->after('deactivated_at')
                ->constrained('users', 'id', 'tenant_memberships_deactivated_by_fk')->nullOnDelete();
        });

        DB::table('tenant_memberships')->whereNull('public_id')->orderBy('id')->select('id')
            ->each(fn ($row) => DB::table('tenant_memberships')->where('id', $row->id)->update(['public_id' => (string) Str::ulid()]));

        Schema::table('tenant_memberships', function (Blueprint $table) {
            $table->unique('public_id', 'tenant_memberships_public_id_uq');
        });
    }

    public function down(): void
    {
        Schema::table('tenant_memberships', function (Blueprint $table) {
            $table->dropForeign('tenant_memberships_deactivated_by_fk');
            $table->dropUnique('tenant_memberships_public_id_uq');
            $table->dropColumn(['public_id', 'branch_scope', 'deactivated_at', 'deactivated_by']);
        });
    }
};
