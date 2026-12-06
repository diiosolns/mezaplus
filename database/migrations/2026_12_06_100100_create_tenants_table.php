<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.1 tenants: one row per restaurant business. Not tenant-owned itself.
 * Lifecycle timestamps (approved/activated/suspended/archived) are additions to the SRS
 * field list so every status change keeps its time (ADR-0012).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique('tenants_public_id_uq');
            $table->string('name', 150);
            $table->string('slug', 50)->unique('tenants_slug_uq');
            $table->string('business_type', 30)->default('restaurant');
            $table->string('status', 20)->default('pending');
            $table->string('timezone', 64)->default('Africa/Dar_es_Salaam');
            $table->char('currency', 3)->default('TZS');
            $table->string('locale', 5)->default('en');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'tenants_status_created_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
