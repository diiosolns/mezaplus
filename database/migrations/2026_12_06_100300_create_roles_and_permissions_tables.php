<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.2 / §08 roles, permissions, role_permissions.
 *
 * roles.tenant_id is NULL for platform roles and for the shared system restaurant roles;
 * Phase 03 adds tenant custom roles (tenant_id set). `tenant_key` is a stored generated
 * column (COALESCE(tenant_id, 0)) so the unique index also covers rows whose tenant_id is
 * NULL (MySQL/MariaDB unique indexes ignore NULLs).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100)->unique('permissions_code_uq');
            $table->string('name', 150);
            $table->string('module', 50);
            $table->string('scope', 20);
            $table->timestamps();

            $table->index(['scope', 'module'], 'permissions_scope_module_ix');
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants', 'id', 'roles_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('tenant_key')->storedAs('coalesce(`tenant_id`, 0)');
            $table->string('name', 100);
            $table->string('code', 50);
            $table->string('scope', 20);
            $table->boolean('is_system')->default(false);
            $table->string('description', 255)->nullable();
            $table->timestamps();

            $table->unique(['scope', 'tenant_key', 'code'], 'roles_scope_tenant_code_uq');
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained('roles', 'id', 'role_permissions_role_fk')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions', 'id', 'role_permissions_permission_fk')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['role_id', 'permission_id'], 'role_permissions_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
    }
};
