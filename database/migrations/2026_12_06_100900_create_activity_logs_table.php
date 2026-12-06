<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.8 activity_logs: append-only audit trail of sensitive actions. tenant_id is NULL
 * for platform-level events. Rows are never updated or deleted by the application.
 * ip_address and request_id are additions to the SRS field list for traceability.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants', 'id', 'activity_logs_tenant_fk')->restrictOnDelete();
            $table->string('actor_type', 20);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 100);
            $table->string('subject_type', 50)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('request_id', 64)->nullable();
            $table->timestamp('occurred_at');

            $table->index(['tenant_id', 'occurred_at'], 'activity_logs_tenant_time_ix');
            $table->index(['subject_type', 'subject_id'], 'activity_logs_subject_ix');
            $table->index(['actor_type', 'actor_id'], 'activity_logs_actor_ix');
            $table->index(['action', 'occurred_at'], 'activity_logs_action_time_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
