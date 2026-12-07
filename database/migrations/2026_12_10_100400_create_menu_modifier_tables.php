<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.4 (ADR-0016): reusable modifier groups (e.g. "Extras") with options that add a
 * fixed amount. Shown for information only: MezaPlus has no ordering or cart.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modifier_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'modifier_groups_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('modifier_groups_public_id_uq');
            $table->string('name', 80);
            $table->json('translations')->nullable();
            $table->unsignedTinyInteger('min_selection')->default(0);
            $table->unsignedTinyInteger('max_selection')->default(1);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'modifier_groups_tenant_id_uq');
            $table->index(['tenant_id', 'status', 'name'], 'modifier_groups_tenant_status_ix');
        });

        Schema::create('modifier_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'modifier_options_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('modifier_group_id');
            $table->char('public_id', 26)->unique('modifier_options_public_id_uq');
            $table->string('name', 80);
            $table->json('translations')->nullable();
            $table->decimal('additional_price', 18, 2)->default(0);
            $table->string('status', 20)->default('active');
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'modifier_group_id', 'sort_order'], 'modifier_options_group_ix');
            $table->foreign(['tenant_id', 'modifier_group_id'], 'modifier_options_group_fk')
                ->references(['tenant_id', 'id'])->on('modifier_groups')->cascadeOnDelete();
        });

        Schema::create('menu_item_modifier_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'menu_item_modifier_groups_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('menu_item_id');
            $table->unsignedBigInteger('modifier_group_id');
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['menu_item_id', 'modifier_group_id'], 'menu_item_modifier_groups_uq');
            $table->index(['tenant_id', 'modifier_group_id'], 'menu_item_modifier_groups_group_ix');
            $table->foreign(['tenant_id', 'menu_item_id'], 'menu_item_modifier_groups_item_fk')
                ->references(['tenant_id', 'id'])->on('menu_items')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'modifier_group_id'], 'menu_item_modifier_groups_group_fk')
                ->references(['tenant_id', 'id'])->on('modifier_groups')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_item_modifier_groups');
        Schema::dropIfExists('modifier_options');
        Schema::dropIfExists('modifier_groups');
    }
};
