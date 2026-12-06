<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SRS §07.1 tenant_settings: per-restaurant key/value settings (JSON values). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'tenant_settings_tenant_fk')->restrictOnDelete();
            $table->string('setting_key', 100);
            $table->json('setting_value')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'setting_key'], 'tenant_settings_key_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_settings');
    }
};
