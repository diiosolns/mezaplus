<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.1 platform_settings: platform-wide key/value settings (e.g. public contact details).
 * Values are JSON-encoded so typed values survive round trips.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->string('setting_key', 100)->unique('platform_settings_key_uq');
            $table->json('setting_value')->nullable();
            $table->foreignId('updated_by')->nullable()
                ->constrained('users', 'id', 'platform_settings_updated_by_fk')
                ->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
    }
};
