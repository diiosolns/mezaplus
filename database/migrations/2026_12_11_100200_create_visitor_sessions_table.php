<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.5 visitor_sessions (ADR-0017). public_id is an HMAC of the browser's random
 * visitor cookie and the restaurant, so the same browser cannot be linked across
 * restaurants. No IP address or user agent is stored. customer_id gets its foreign key
 * in Phase 09. Expired rows are removed by CleanupExpiredVisitorSessionsJob.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visitor_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'visitor_sessions_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 64)->charset('ascii')->collation('ascii_bin');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('device_type', 10);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('expires_at');

            $table->unique(['tenant_id', 'public_id'], 'visitor_sessions_public_uq');
            $table->unique(['tenant_id', 'id'], 'visitor_sessions_tenant_id_uq');
            $table->index('expires_at', 'visitor_sessions_expires_ix');
            $table->index(['tenant_id', 'first_seen_at'], 'visitor_sessions_first_seen_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visitor_sessions');
    }
};
