<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.4 (ADR-0016): menu translations, branch assignment and schedules; menus gain
 * archived_at. Additive only: the existing menus rows (onboarding drafts) are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menus', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable()->after('published_at');
        });

        Schema::create('menu_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'menu_translations_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('menu_id');
            $table->string('locale', 5);
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['menu_id', 'locale'], 'menu_translations_menu_locale_uq');
            $table->index(['tenant_id', 'menu_id'], 'menu_translations_tenant_menu_ix');
            $table->foreign(['tenant_id', 'menu_id'], 'menu_translations_menu_fk')
                ->references(['tenant_id', 'id'])->on('menus')->cascadeOnDelete();
        });

        Schema::create('menu_branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'menu_branches_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('menu_id');
            $table->unsignedBigInteger('branch_id');
            $table->timestamps();

            $table->unique(['menu_id', 'branch_id'], 'menu_branches_menu_branch_uq');
            $table->index(['tenant_id', 'branch_id'], 'menu_branches_tenant_branch_ix');
            $table->foreign(['tenant_id', 'menu_id'], 'menu_branches_menu_fk')
                ->references(['tenant_id', 'id'])->on('menus')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'branch_id'], 'menu_branches_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->cascadeOnDelete();
        });

        Schema::create('menu_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'menu_schedules_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('menu_id');
            $table->unsignedTinyInteger('day_of_week');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->timestamps();

            $table->index(['tenant_id', 'menu_id', 'day_of_week'], 'menu_schedules_menu_day_ix');
            $table->foreign(['tenant_id', 'menu_id'], 'menu_schedules_menu_fk')
                ->references(['tenant_id', 'id'])->on('menus')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_schedules');
        Schema::dropIfExists('menu_branches');
        Schema::dropIfExists('menu_translations');
        Schema::table('menus', function (Blueprint $table) {
            $table->dropColumn('archived_at');
        });
    }
};
