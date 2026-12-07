<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.4 (ADR-0016): reusable menu items (owned by the restaurant, placed in menus
 * through categories), their translations, images, variants and branch overrides. Every
 * pivot uses composite (tenant_id, x) foreign keys, so it cannot join two restaurants.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'menu_items_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('menu_items_public_id_uq');
            $table->string('name', 150);
            $table->string('slug', 160);
            $table->text('description')->nullable();
            $table->decimal('base_price', 18, 2);
            $table->char('currency', 3);
            $table->unsignedSmallInteger('preparation_minutes')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'menu_items_tenant_id_uq');
            $table->unique(['tenant_id', 'slug'], 'menu_items_tenant_slug_uq');
            $table->index(['tenant_id', 'status', 'name'], 'menu_items_tenant_status_ix');
        });

        Schema::create('menu_item_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'menu_item_categories_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('menu_item_id');
            $table->unsignedBigInteger('category_id');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['category_id', 'menu_item_id'], 'menu_item_categories_category_item_uq');
            $table->index(['tenant_id', 'menu_item_id'], 'menu_item_categories_item_ix');
            $table->foreign(['tenant_id', 'menu_item_id'], 'menu_item_categories_item_fk')
                ->references(['tenant_id', 'id'])->on('menu_items')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'category_id'], 'menu_item_categories_category_fk')
                ->references(['tenant_id', 'id'])->on('menu_categories')->cascadeOnDelete();
        });

        Schema::create('menu_item_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'menu_item_translations_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('menu_item_id');
            $table->string('locale', 5);
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['menu_item_id', 'locale'], 'menu_item_translations_item_locale_uq');
            $table->index(['tenant_id', 'menu_item_id'], 'menu_item_translations_tenant_item_ix');
            $table->foreign(['tenant_id', 'menu_item_id'], 'menu_item_translations_item_fk')
                ->references(['tenant_id', 'id'])->on('menu_items')->cascadeOnDelete();
        });

        Schema::create('menu_item_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'menu_item_images_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('menu_item_id');
            $table->unsignedBigInteger('media_id');
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->unique('media_id', 'menu_item_images_media_uq');
            $table->index(['tenant_id', 'menu_item_id', 'sort_order'], 'menu_item_images_item_ix');
            $table->foreign(['tenant_id', 'menu_item_id'], 'menu_item_images_item_fk')
                ->references(['tenant_id', 'id'])->on('menu_items')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'media_id'], 'menu_item_images_media_fk')
                ->references(['tenant_id', 'id'])->on('media_assets')->restrictOnDelete();
        });

        Schema::create('menu_item_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'menu_item_variants_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('menu_item_id');
            $table->char('public_id', 26)->unique('menu_item_variants_public_id_uq');
            $table->string('name', 80);
            $table->json('translations')->nullable();
            $table->decimal('price', 18, 2);
            $table->string('status', 20)->default('active');
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'menu_item_variants_tenant_id_uq');
            $table->index(['tenant_id', 'menu_item_id', 'sort_order'], 'menu_item_variants_item_ix');
            $table->foreign(['tenant_id', 'menu_item_id'], 'menu_item_variants_item_fk')
                ->references(['tenant_id', 'id'])->on('menu_items')->cascadeOnDelete();
        });

        Schema::create('menu_item_branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'menu_item_branches_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('menu_item_id');
            $table->unsignedBigInteger('branch_id');
            $table->decimal('price_override', 18, 2)->nullable();
            $table->boolean('is_available')->default(true);
            $table->timestamps();

            $table->unique(['menu_item_id', 'branch_id'], 'menu_item_branches_item_branch_uq');
            $table->index(['tenant_id', 'branch_id'], 'menu_item_branches_tenant_branch_ix');
            $table->foreign(['tenant_id', 'menu_item_id'], 'menu_item_branches_item_fk')
                ->references(['tenant_id', 'id'])->on('menu_items')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'branch_id'], 'menu_item_branches_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->cascadeOnDelete();
        });

        Schema::create('variant_branch_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'variant_branch_prices_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('variant_id');
            $table->unsignedBigInteger('branch_id');
            $table->decimal('price', 18, 2)->nullable();
            $table->boolean('is_available')->default(true);
            $table->timestamps();

            $table->unique(['variant_id', 'branch_id'], 'variant_branch_prices_variant_branch_uq');
            $table->index(['tenant_id', 'branch_id'], 'variant_branch_prices_tenant_branch_ix');
            $table->foreign(['tenant_id', 'variant_id'], 'variant_branch_prices_variant_fk')
                ->references(['tenant_id', 'id'])->on('menu_item_variants')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'branch_id'], 'variant_branch_prices_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('variant_branch_prices');
        Schema::dropIfExists('menu_item_branches');
        Schema::dropIfExists('menu_item_variants');
        Schema::dropIfExists('menu_item_images');
        Schema::dropIfExists('menu_item_translations');
        Schema::dropIfExists('menu_item_categories');
        Schema::dropIfExists('menu_items');
    }
};
