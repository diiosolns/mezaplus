<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.2 membership_branches: the branches a `selected`-scope membership may act in.
 * Both composite foreign keys include tenant_id, so a membership can never be linked to
 * another restaurant's branch at the database level.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'membership_branches_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('membership_id');
            $table->unsignedBigInteger('branch_id');
            $table->timestamps();

            $table->unique(['membership_id', 'branch_id'], 'membership_branches_uq');
            $table->index(['tenant_id', 'membership_id'], 'membership_branches_tenant_membership_ix');
            $table->index(['tenant_id', 'branch_id'], 'membership_branches_tenant_branch_ix');
            $table->foreign(['tenant_id', 'membership_id'], 'membership_branches_membership_fk')
                ->references(['tenant_id', 'id'])->on('tenant_memberships')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'branch_id'], 'membership_branches_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_branches');
    }
};
