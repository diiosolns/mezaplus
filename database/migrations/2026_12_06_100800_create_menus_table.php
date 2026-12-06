<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.4 menus (minimum needed for onboarding's draft menu). Phase 06 adds
 * menu_translations, menu_branches, menu_schedules, categories and items, all referencing
 * menus through the composite (tenant_id, id) key. Draft menus are never public.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'menus_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('menus_public_id_uq');
            $table->string('name', 120);
            $table->string('slug', 60);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'slug'], 'menus_tenant_slug_uq');
            $table->unique(['tenant_id', 'id'], 'menus_tenant_id_uq');
            $table->index(['tenant_id', 'status', 'sort_order'], 'menus_tenant_status_sort_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menus');
    }
};
