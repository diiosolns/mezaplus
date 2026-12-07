<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.5 qr_scan_events and engagement_events (ADR-0017). A scan is not a visit: scans
 * are recorded per QR code; visits and page views are engagement events. table_id on scans
 * is an addition to the SRS field list. visitor_id is set to null when an expired visitor
 * session is cleaned up; customer_id gets its foreign key in Phase 09. Events are append-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qr_scan_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'qr_scan_events_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('qr_code_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('table_id')->nullable();
            $table->foreignId('visitor_id')->nullable()->constrained('visitor_sessions', 'id', 'qr_scan_events_visitor_fk')->nullOnDelete();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('device_type', 10);
            $table->timestamp('scanned_at');

            $table->index(['tenant_id', 'scanned_at'], 'qr_scan_events_tenant_time_ix');
            $table->index(['qr_code_id', 'scanned_at'], 'qr_scan_events_code_time_ix');
            $table->index(['tenant_id', 'branch_id', 'scanned_at'], 'qr_scan_events_branch_time_ix');
            $table->foreign(['tenant_id', 'qr_code_id'], 'qr_scan_events_code_fk')
                ->references(['tenant_id', 'id'])->on('qr_codes')->restrictOnDelete();
            $table->foreign(['tenant_id', 'branch_id'], 'qr_scan_events_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'table_id'], 'qr_scan_events_table_fk')
                ->references(['tenant_id', 'id'])->on('restaurant_tables')->restrictOnDelete();
        });

        Schema::create('engagement_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'engagement_events_tenant_fk')->restrictOnDelete();
            $table->foreignId('visitor_id')->nullable()->constrained('visitor_sessions', 'id', 'engagement_events_visitor_fk')->nullOnDelete();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('event_type', 30);
            $table->string('subject_type', 30)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->timestamp('occurred_at');

            $table->index(['tenant_id', 'event_type', 'occurred_at'], 'engagement_events_type_time_ix');
            $table->index(['tenant_id', 'subject_type', 'subject_id'], 'engagement_events_subject_ix');
            $table->index(['tenant_id', 'branch_id', 'occurred_at'], 'engagement_events_branch_time_ix');
            $table->foreign(['tenant_id', 'branch_id'], 'engagement_events_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('engagement_events');
        Schema::dropIfExists('qr_scan_events');
    }
};
