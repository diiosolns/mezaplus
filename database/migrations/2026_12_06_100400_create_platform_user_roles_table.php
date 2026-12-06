<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.2 platform_user_roles: platform (MezaPlus staff) roles, kept separate from
 * restaurant memberships (ADR-0010). Replaces the ADR-0005 email allow-list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_user_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users', 'id', 'platform_user_roles_user_fk')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles', 'id', 'platform_user_roles_role_fk')->restrictOnDelete();
            $table->foreignId('granted_by')->nullable()->constrained('users', 'id', 'platform_user_roles_granted_by_fk')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'role_id'], 'platform_user_roles_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_user_roles');
    }
};
