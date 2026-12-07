<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.5 qr_codes (ADR-0017). The public token is permanent, globally unique and
 * case-sensitive (ascii_bin). Destinations are checked by the service and again here:
 * composite foreign keys keep the branch and table inside the restaurant and the table
 * inside the branch, and a CHECK constraint enforces the type/destination combinations.
 * campaign_id has no foreign key until Phase 08 creates campaigns.
 *
 * restaurant_tables gains a unique (tenant_id, branch_id, id) index for the table key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurant_tables', function (Blueprint $table) {
            $table->unique(['tenant_id', 'branch_id', 'id'], 'restaurant_tables_branch_id_uq');
        });

        Schema::create('qr_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'qr_codes_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('qr_codes_public_id_uq');
            $table->string('public_token', 32)->charset('ascii')->collation('ascii_bin')->unique('qr_codes_token_uq');
            $table->string('type', 20);
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('table_id')->nullable();
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->string('name', 80);
            $table->string('status', 20)->default('active');
            $table->json('design_settings')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'qr_codes_created_by_fk')->nullOnDelete();
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'qr_codes_tenant_id_uq');
            $table->index(['tenant_id', 'status', 'type'], 'qr_codes_tenant_status_ix');
            $table->index(['tenant_id', 'branch_id', 'table_id'], 'qr_codes_branch_table_ix');
            $table->foreign(['tenant_id', 'branch_id'], 'qr_codes_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'branch_id', 'table_id'], 'qr_codes_table_fk')
                ->references(['tenant_id', 'branch_id', 'id'])->on('restaurant_tables')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE qr_codes ADD CONSTRAINT qr_codes_destination_chk CHECK (
            (type = 'restaurant' AND branch_id IS NULL AND table_id IS NULL)
            OR (type = 'branch' AND branch_id IS NOT NULL AND table_id IS NULL)
            OR (type = 'table' AND branch_id IS NOT NULL AND table_id IS NOT NULL)
            OR (type IN ('campaign', 'loyalty', 'feedback') AND table_id IS NULL)
        )");
    }

    public function down(): void
    {
        Schema::dropIfExists('qr_codes');
        Schema::table('restaurant_tables', function (Blueprint $table) {
            $table->dropUnique('restaurant_tables_branch_id_uq');
        });
    }
};
