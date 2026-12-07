<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.4 (ADR-0016): categories and subcategories of one menu. The parent foreign key
 * (tenant_id, menu_id, parent_id) makes a parent from another menu or restaurant impossible;
 * depth and cycles are checked by MenuCategoryService.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'menu_categories_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('menu_id');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->char('public_id', 26)->unique('menu_categories_public_id_uq');
            $table->string('name', 120);
            $table->string('slug', 80);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('image_id')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'menu_categories_tenant_id_uq');
            $table->unique(['tenant_id', 'menu_id', 'id'], 'menu_categories_tenant_menu_id_uq');
            $table->unique(['menu_id', 'slug'], 'menu_categories_menu_slug_uq');
            $table->index(['tenant_id', 'menu_id', 'parent_id', 'sort_order'], 'menu_categories_tree_ix');
            $table->foreign(['tenant_id', 'menu_id'], 'menu_categories_menu_fk')
                ->references(['tenant_id', 'id'])->on('menus')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'menu_id', 'parent_id'], 'menu_categories_parent_fk')
                ->references(['tenant_id', 'menu_id', 'id'])->on('menu_categories')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'image_id'], 'menu_categories_image_fk')
                ->references(['tenant_id', 'id'])->on('media_assets')->restrictOnDelete();
        });

        Schema::create('category_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'category_translations_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('category_id');
            $table->string('locale', 5);
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['category_id', 'locale'], 'category_translations_category_locale_uq');
            $table->index(['tenant_id', 'category_id'], 'category_translations_tenant_category_ix');
            $table->foreign(['tenant_id', 'category_id'], 'category_translations_category_fk')
                ->references(['tenant_id', 'id'])->on('menu_categories')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_translations');
        Schema::dropIfExists('menu_categories');
    }
};
