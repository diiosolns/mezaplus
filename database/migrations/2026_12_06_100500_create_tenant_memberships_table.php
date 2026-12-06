<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.2 tenant_memberships: a user's membership of one restaurant. A user may belong
 * to many restaurants (unique tenant + user). The (tenant_id, id) unique key is the target
 * of composite tenant-aware foreign keys (membership_roles, later membership_branches and
 * employee_profiles in Phase 03).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'tenant_memberships_tenant_fk')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users', 'id', 'tenant_memberships_user_fk')->restrictOnDelete();
            $table->boolean('is_owner')->default(false);
            $table->string('status', 20)->default('active');
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id'], 'tenant_memberships_tenant_user_uq');
            $table->unique(['tenant_id', 'id'], 'tenant_memberships_tenant_id_uq');
            $table->index(['user_id', 'status'], 'tenant_memberships_user_status_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_memberships');
    }
};
