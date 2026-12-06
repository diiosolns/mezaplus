<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.3 branches (minimum needed for onboarding's primary branch). Phase 05 adds
 * branch hours, exceptions and tables; Phase 03 adds membership_branches.
 *
 * `is_primary` is an addition to the SRS field list. `primary_tenant_id` is a stored
 * generated column that equals tenant_id only for the primary branch, so the unique index
 * allows at most one primary branch per tenant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'branches_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('branches_public_id_uq');
            $table->string('name', 120);
            $table->string('slug', 60);
            $table->string('address', 255)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('status', 20)->default('active');
            $table->boolean('is_primary')->default(false);
            $table->unsignedBigInteger('primary_tenant_id')->nullable()
                ->storedAs('(case when `is_primary` = 1 then `tenant_id` else null end)');
            $table->timestamps();

            $table->unique(['tenant_id', 'slug'], 'branches_tenant_slug_uq');
            $table->unique(['tenant_id', 'id'], 'branches_tenant_id_uq');
            $table->unique('primary_tenant_id', 'branches_one_primary_uq');
            $table->index(['tenant_id', 'status'], 'branches_tenant_status_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
