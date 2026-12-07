<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.1 tenant_subscriptions. One row per restaurant (unique tenant_id): the current
 * subscription; history lives in invoices and the activity log (ADR-0014).
 * Additions: public_id, is_trial, billing_cycle/currency/price (current price snapshot),
 * cancel_at_period_end, pending_plan_id/pending_plan_starts_at (scheduled downgrade),
 * restricted_at and reminders_sent (de-duplicates reminder emails).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique('tenant_subscriptions_public_id_uq');
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'tenant_subscriptions_tenant_fk')->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans', 'id', 'tenant_subscriptions_plan_fk')->restrictOnDelete();
            $table->string('status', 20);
            $table->boolean('is_trial')->default(false);
            $table->string('billing_cycle', 20)->default('monthly');
            $table->char('currency', 3);
            $table->decimal('price', 18, 2);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->foreignId('pending_plan_id')->nullable()->constrained('subscription_plans', 'id', 'tenant_subscriptions_pending_plan_fk')->restrictOnDelete();
            $table->timestamp('pending_plan_starts_at')->nullable();
            $table->timestamp('restricted_at')->nullable();
            $table->json('reminders_sent')->nullable();
            $table->timestamps();

            $table->unique('tenant_id', 'tenant_subscriptions_tenant_uq');
            $table->unique(['tenant_id', 'id'], 'tenant_subscriptions_tenant_id_uq');
            $table->index(['status', 'ends_at'], 'tenant_subscriptions_status_ends_ix');
            $table->index('grace_ends_at', 'tenant_subscriptions_grace_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_subscriptions');
    }
};
