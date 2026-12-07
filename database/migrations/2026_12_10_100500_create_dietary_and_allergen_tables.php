<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.4 (ADR-0016): dietary tags (per restaurant: defaults plus their own) and the
 * shared allergen list (not tenant-owned; seeded by MenuReferenceSeeder).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dietary_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'dietary_tags_tenant_fk')->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name', 60);
            $table->json('translations')->nullable();
            $table->boolean('is_default')->default(false);
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'dietary_tags_tenant_id_uq');
            $table->unique(['tenant_id', 'code'], 'dietary_tags_tenant_code_uq');
        });

        Schema::create('menu_item_dietary_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'menu_item_dietary_tags_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('menu_item_id');
            $table->unsignedBigInteger('dietary_tag_id');
            $table->timestamps();

            $table->unique(['menu_item_id', 'dietary_tag_id'], 'menu_item_dietary_tags_uq');
            $table->index(['tenant_id', 'dietary_tag_id'], 'menu_item_dietary_tags_tag_ix');
            $table->foreign(['tenant_id', 'menu_item_id'], 'menu_item_dietary_tags_item_fk')
                ->references(['tenant_id', 'id'])->on('menu_items')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'dietary_tag_id'], 'menu_item_dietary_tags_tag_fk')
                ->references(['tenant_id', 'id'])->on('dietary_tags')->cascadeOnDelete();
        });

        Schema::create('allergens', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique('allergens_code_uq');
            $table->string('name', 60);
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('menu_item_allergens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'menu_item_allergens_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('menu_item_id');
            $table->foreignId('allergen_id')->constrained('allergens', 'id', 'menu_item_allergens_allergen_fk')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['menu_item_id', 'allergen_id'], 'menu_item_allergens_uq');
            $table->index(['tenant_id', 'menu_item_id'], 'menu_item_allergens_item_ix');
            $table->foreign(['tenant_id', 'menu_item_id'], 'menu_item_allergens_item_fk')
                ->references(['tenant_id', 'id'])->on('menu_items')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_item_allergens');
        Schema::dropIfExists('allergens');
        Schema::dropIfExists('menu_item_dietary_tags');
        Schema::dropIfExists('dietary_tags');
    }
};
