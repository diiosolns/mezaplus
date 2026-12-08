<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.6 campaigns and their configuration (ADR-0018). Every table is tenant-owned and
 * every reference is a composite (tenant_id, …) foreign key, so a campaign can only point
 * at this restaurant's branches, items, categories and images.
 *
 * Additions to the SRS field list (ADR-0018 §19): campaigns.audience, terms,
 * voucher_validity_minutes, created_by and the lifecycle timestamps. Rules are a fixed
 * allowlist (rule_type, operator) checked by CHECK constraints: nothing executable is ever
 * stored. campaign_limits holds the quota counters that claims and redemptions lock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'campaigns_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('campaigns_public_id_uq');
            $table->string('name', 80);
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->text('terms')->nullable();
            $table->unsignedBigInteger('banner_id')->nullable();
            $table->string('offer_type', 20);
            $table->string('audience', 20)->default('anyone');
            $table->unsignedSmallInteger('priority')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('status', 20)->default('draft');
            $table->boolean('is_stackable')->default(false);
            $table->unsignedInteger('voucher_validity_minutes')->default(1440);
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'campaigns_created_by_fk')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'campaigns_tenant_id_uq');
            $table->index(['tenant_id', 'status', 'starts_at'], 'campaigns_tenant_status_ix');
            $table->index(['status', 'starts_at'], 'campaigns_status_start_ix');
            $table->index(['status', 'ends_at'], 'campaigns_status_end_ix');
            $table->foreign(['tenant_id', 'banner_id'], 'campaigns_banner_fk')
                ->references(['tenant_id', 'id'])->on('media_assets')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE campaigns ADD CONSTRAINT campaigns_values_chk CHECK (
            status IN ('draft', 'scheduled', 'active', 'paused', 'ended', 'archived')
            AND audience IN ('anyone', 'verified')
            AND (starts_at IS NULL OR ends_at IS NULL OR ends_at > starts_at)
            AND voucher_validity_minutes BETWEEN 15 AND 129600
        )");

        Schema::create('campaign_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'campaign_rewards_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('campaign_id');
            $table->string('reward_type', 20);
            $table->decimal('discount_value', 18, 2)->nullable();
            $table->unsignedBigInteger('reward_item_id')->nullable();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->decimal('max_discount_amount', 18, 2)->nullable();
            $table->timestamps();

            $table->unique('campaign_id', 'campaign_rewards_campaign_uq');
            $table->foreign(['tenant_id', 'campaign_id'], 'campaign_rewards_campaign_fk')
                ->references(['tenant_id', 'id'])->on('campaigns')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'reward_item_id'], 'campaign_rewards_item_fk')
                ->references(['tenant_id', 'id'])->on('menu_items')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE campaign_rewards ADD CONSTRAINT campaign_rewards_values_chk CHECK (
            (reward_type = 'percentage' AND discount_value > 0 AND discount_value <= 100 AND reward_item_id IS NULL)
            OR (reward_type = 'fixed' AND discount_value > 0 AND reward_item_id IS NULL AND max_discount_amount IS NULL)
            OR (reward_type = 'free_item' AND reward_item_id IS NOT NULL AND discount_value IS NULL)
            OR (reward_type = 'bogo' AND reward_item_id IS NULL AND discount_value IS NULL)
        )");

        Schema::create('campaign_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'campaign_rules_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('campaign_id');
            $table->string('rule_type', 30);
            $table->string('operator', 10);
            $table->string('rule_value', 40);
            $table->timestamps();

            $table->unique(['campaign_id', 'rule_type'], 'campaign_rules_campaign_type_uq');
            $table->foreign(['tenant_id', 'campaign_id'], 'campaign_rules_campaign_fk')
                ->references(['tenant_id', 'id'])->on('campaigns')->cascadeOnDelete();
        });

        DB::statement("ALTER TABLE campaign_rules ADD CONSTRAINT campaign_rules_allowlist_chk CHECK (
            (rule_type = 'min_spend' AND operator = 'gte')
            OR (rule_type = 'min_eligible_quantity' AND operator = 'gte')
        )");

        Schema::create('campaign_branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'campaign_branches_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('campaign_id');
            $table->unsignedBigInteger('branch_id');
            $table->timestamps();

            $table->unique(['campaign_id', 'branch_id'], 'campaign_branches_uq');
            $table->index(['tenant_id', 'branch_id'], 'campaign_branches_branch_ix');
            $table->foreign(['tenant_id', 'campaign_id'], 'campaign_branches_campaign_fk')
                ->references(['tenant_id', 'id'])->on('campaigns')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'branch_id'], 'campaign_branches_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
        });

        Schema::create('campaign_menu_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'campaign_menu_items_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('campaign_id');
            $table->unsignedBigInteger('menu_item_id');
            $table->timestamps();

            $table->unique(['campaign_id', 'menu_item_id'], 'campaign_menu_items_uq');
            $table->index(['tenant_id', 'menu_item_id'], 'campaign_menu_items_item_ix');
            $table->foreign(['tenant_id', 'campaign_id'], 'campaign_menu_items_campaign_fk')
                ->references(['tenant_id', 'id'])->on('campaigns')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'menu_item_id'], 'campaign_menu_items_item_fk')
                ->references(['tenant_id', 'id'])->on('menu_items')->cascadeOnDelete();
        });

        Schema::create('campaign_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'campaign_categories_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('campaign_id');
            $table->unsignedBigInteger('category_id');
            $table->timestamps();

            $table->unique(['campaign_id', 'category_id'], 'campaign_categories_uq');
            $table->index(['tenant_id', 'category_id'], 'campaign_categories_category_ix');
            $table->foreign(['tenant_id', 'campaign_id'], 'campaign_categories_campaign_fk')
                ->references(['tenant_id', 'id'])->on('campaigns')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'category_id'], 'campaign_categories_category_fk')
                ->references(['tenant_id', 'id'])->on('menu_categories')->cascadeOnDelete();
        });

        Schema::create('campaign_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'campaign_schedules_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('campaign_id');
            $table->unsignedTinyInteger('day_of_week');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->timestamps();

            $table->index(['tenant_id', 'campaign_id', 'day_of_week'], 'campaign_schedules_day_ix');
            $table->foreign(['tenant_id', 'campaign_id'], 'campaign_schedules_campaign_fk')
                ->references(['tenant_id', 'id'])->on('campaigns')->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE campaign_schedules ADD CONSTRAINT campaign_schedules_window_chk CHECK (
            day_of_week BETWEEN 1 AND 7 AND ends_at > starts_at
        )');

        Schema::create('campaign_limits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'campaign_limits_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('campaign_id');
            $table->unsignedInteger('max_claims')->nullable();
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->unsignedInteger('per_customer_limit')->nullable();
            $table->unsignedInteger('claimed_count')->default(0);
            $table->unsignedInteger('redeemed_count')->default(0);
            $table->timestamps();

            $table->unique('campaign_id', 'campaign_limits_campaign_uq');
            $table->foreign(['tenant_id', 'campaign_id'], 'campaign_limits_campaign_fk')
                ->references(['tenant_id', 'id'])->on('campaigns')->cascadeOnDelete();
        });

        // The counters can never pass the quota, whatever the code does (ADR-0018 §9).
        DB::statement('ALTER TABLE campaign_limits ADD CONSTRAINT campaign_limits_counts_chk CHECK (
            (max_claims IS NULL OR claimed_count <= max_claims)
            AND (max_redemptions IS NULL OR redeemed_count <= max_redemptions)
            AND redeemed_count <= claimed_count
        )');
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_limits');
        Schema::dropIfExists('campaign_schedules');
        Schema::dropIfExists('campaign_categories');
        Schema::dropIfExists('campaign_menu_items');
        Schema::dropIfExists('campaign_branches');
        Schema::dropIfExists('campaign_rules');
        Schema::dropIfExists('campaign_rewards');
        Schema::dropIfExists('campaigns');
    }
};
