<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.1 subscription_plans, subscription_plan_prices, features, plan_features.
 * Platform-level reference data (not tenant-owned). Seeded by BillingCatalogSeeder with the
 * SRS §11.3 proposals and edited by the platform owner (ADR-0014).
 * Additions: plans.public_id/is_public/sort_order, prices.is_active, features.type.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique('subscription_plans_public_id_uq');
            $table->string('code', 50)->unique('subscription_plans_code_uq');
            $table->string('name', 100);
            $table->string('description', 255)->nullable();
            $table->string('status', 20)->default('active');
            $table->boolean('is_public')->default(true);
            $table->unsignedSmallInteger('trial_days')->default(14);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['status', 'sort_order'], 'subscription_plans_status_sort_ix');
        });

        Schema::create('subscription_plan_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('subscription_plans', 'id', 'subscription_plan_prices_plan_fk')->cascadeOnDelete();
            $table->char('currency', 3);
            $table->string('billing_cycle', 20)->default('monthly');
            $table->decimal('price', 18, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['plan_id', 'currency', 'billing_cycle'], 'subscription_plan_prices_uq');
        });

        Schema::create('features', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100)->unique('features_code_uq');
            $table->string('name', 150);
            $table->string('description', 255)->nullable();
            $table->string('type', 20)->default('boolean');
            $table->timestamps();
        });

        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('subscription_plans', 'id', 'plan_features_plan_fk')->cascadeOnDelete();
            $table->foreignId('feature_id')->constrained('features', 'id', 'plan_features_feature_fk')->restrictOnDelete();
            $table->boolean('is_enabled')->default(false);
            $table->unsignedInteger('usage_limit')->nullable(); // NULL = unlimited
            $table->timestamps();

            $table->unique(['plan_id', 'feature_id'], 'plan_features_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_features');
        Schema::dropIfExists('features');
        Schema::dropIfExists('subscription_plan_prices');
        Schema::dropIfExists('subscription_plans');
    }
};
