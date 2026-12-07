<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.3 restaurant_profiles, restaurant_branding, restaurant_social_links (one profile
 * and one branding row per restaurant). The profile references media_assets through
 * composite (tenant_id, media id) keys instead of storing file paths (ADR-0015), so a
 * profile can never point at another restaurant's image.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique('restaurant_profiles_tenant_uq')
                ->constrained('tenants', 'id', 'restaurant_profiles_tenant_fk')->restrictOnDelete();
            $table->string('display_name', 150);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('logo_media_id')->nullable();
            $table->unsignedBigInteger('cover_media_id')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('website', 255)->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'logo_media_id'], 'restaurant_profiles_logo_fk')
                ->references(['tenant_id', 'id'])->on('media_assets')->restrictOnDelete();
            $table->foreign(['tenant_id', 'cover_media_id'], 'restaurant_profiles_cover_fk')
                ->references(['tenant_id', 'id'])->on('media_assets')->restrictOnDelete();
        });

        Schema::create('restaurant_branding', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique('restaurant_branding_tenant_uq')
                ->constrained('tenants', 'id', 'restaurant_branding_tenant_fk')->restrictOnDelete();
            $table->char('primary_color', 7)->default('#206bc4');
            $table->char('secondary_color', 7)->nullable();
            $table->string('theme', 10)->default('auto');
            $table->string('layout', 10)->default('list');
            $table->string('font', 20)->default('system');
            $table->timestamps();
        });

        Schema::create('restaurant_social_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'restaurant_social_links_tenant_fk')->restrictOnDelete();
            $table->string('platform', 20);
            $table->string('url', 255);
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'platform'], 'restaurant_social_links_platform_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_social_links');
        Schema::dropIfExists('restaurant_branding');
        Schema::dropIfExists('restaurant_profiles');
    }
};
