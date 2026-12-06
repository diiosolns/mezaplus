<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marketing contact and demo requests (ADR-0006). Not tenant-owned: submitted by prospects
 * before any tenant exists. Holds only what the prospect typed; no IP address is stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_inquiries', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique('contact_inq_public_id_uq');
            $table->string('type', 20);
            $table->string('name', 120);
            $table->string('email', 191);
            $table->string('phone', 20)->nullable();
            $table->string('business_name', 150)->nullable();
            $table->text('message');
            $table->string('locale', 5);
            $table->string('status', 20)->default('new');
            $table->timestamps();

            $table->index(['status', 'created_at'], 'contact_inq_status_created_ix');
            $table->index('email', 'contact_inq_email_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_inquiries');
    }
};
