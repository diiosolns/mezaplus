<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.1 invoices and invoice_items (tenant-owned). Invoices keep a full snapshot of
 * what was billed (plan, price, currency, period, tax rate) so later plan edits never change
 * history. `open_subscription_id` (generated) allows at most one open (issued) invoice per
 * subscription. Additions are listed in ADR-0014.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique('invoices_public_id_uq');
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'invoices_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('subscription_id');
            $table->string('invoice_number', 30)->unique('invoices_number_uq');
            $table->string('type', 20);
            $table->string('status', 20)->default('issued');
            $table->foreignId('plan_id')->nullable()->constrained('subscription_plans', 'id', 'invoices_plan_fk')->restrictOnDelete();
            $table->string('plan_code', 50)->nullable();
            $table->string('plan_name', 100)->nullable();
            $table->string('billing_cycle', 20)->nullable();
            $table->timestamp('period_starts_at')->nullable();
            $table->timestamp('period_ends_at')->nullable();
            $table->decimal('subtotal', 18, 2);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('tax', 18, 2)->default(0);
            $table->decimal('total', 18, 2);
            $table->decimal('amount_paid', 18, 2)->default(0);
            $table->char('currency', 3);
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'invoices_created_by_fk')->nullOnDelete();
            $table->timestamps();
            $table->unsignedBigInteger('open_subscription_id')->nullable()
                ->storedAs("(case when `status` = 'issued' then `subscription_id` else null end)");

            $table->unique(['tenant_id', 'id'], 'invoices_tenant_id_uq');
            $table->unique('open_subscription_id', 'invoices_one_open_uq');
            $table->index(['tenant_id', 'status', 'due_at'], 'invoices_tenant_status_due_ix');
            $table->index(['status', 'issued_at'], 'invoices_status_issued_ix');
            $table->foreign(['tenant_id', 'subscription_id'], 'invoices_subscription_fk')
                ->references(['tenant_id', 'id'])->on('tenant_subscriptions')->restrictOnDelete();
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'invoice_items_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('invoice_id');
            $table->string('description', 255);
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('amount', 18, 2);
            $table->timestamps();

            $table->index(['tenant_id', 'invoice_id'], 'invoice_items_tenant_invoice_ix');
            $table->foreign(['tenant_id', 'invoice_id'], 'invoice_items_invoice_fk')
                ->references(['tenant_id', 'id'])->on('invoices')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
    }
};
