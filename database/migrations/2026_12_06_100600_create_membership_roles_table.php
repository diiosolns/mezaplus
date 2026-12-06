<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.2 membership_roles. The composite foreign key (tenant_id, membership_id) →
 * tenant_memberships (tenant_id, id) makes a cross-tenant assignment impossible at the
 * database level. Whether the role may be used by the tenant (system role or the tenant's
 * own custom role) is checked by the access service.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'membership_roles_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('membership_id');
            $table->foreignId('role_id')->constrained('roles', 'id', 'membership_roles_role_fk')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['membership_id', 'role_id'], 'membership_roles_uq');
            $table->index(['tenant_id', 'membership_id'], 'membership_roles_tenant_membership_ix');
            $table->foreign(['tenant_id', 'membership_id'], 'membership_roles_membership_fk')
                ->references(['tenant_id', 'id'])->on('tenant_memberships')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_roles');
    }
};
