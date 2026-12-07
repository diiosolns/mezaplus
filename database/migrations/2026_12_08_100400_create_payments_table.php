<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.1 payments (tenant-owned). Payments are made outside MezaPlus and recorded
 * manually (no gateway, ADR-0014). `reference_key` (generated: method + normalised
 * reference unless rejected) is unique, so one bank/mobile-money reference can never be
 * counted twice; `idempotency_key` makes a re-submitted form a no-op.
 * Additions: public_id, submitted_by/recorded_by/confirmed_at/rejected_at/rejection_reason,
 * idempotency_key, notes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique('payments_public_id_uq');
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'payments_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('invoice_id');
            $table->decimal('amount', 18, 2);
            $table->char('currency', 3);
            $table->string('method', 20);
            $table->string('reference', 100);
            $table->string('status', 20)->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users', 'id', 'payments_submitted_by_fk')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users', 'id', 'payments_recorded_by_fk')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->char('idempotency_key', 26)->nullable()->unique('payments_idempotency_uq');
            $table->string('notes', 255)->nullable();
            $table->timestamps();
            $table->string('reference_key', 130)->nullable()
                ->storedAs("(case when `status` <> 'rejected' then concat(`method`, ':', `reference`) else null end)");

            $table->unique('reference_key', 'payments_reference_uq');
            $table->index(['tenant_id', 'invoice_id'], 'payments_tenant_invoice_ix');
            $table->index(['status', 'created_at'], 'payments_status_created_ix');
            $table->foreign(['tenant_id', 'invoice_id'], 'payments_invoice_fk')
                ->references(['tenant_id', 'id'])->on('invoices')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
