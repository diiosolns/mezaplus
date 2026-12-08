<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.7 loyalty_programs, loyalty_program_branches and loyalty_rewards (ADR-0020).
 *
 * - A programme counts points (earning_rate points per spend_unit TZS) or visit stamps
 *   (earning_rate stamps per qualifying visit). One live programme per restaurant: live_marker
 *   is 1 while active or paused and NULL otherwise, with a unique key.
 * - Units are whole numbers (signed BIGINT in the ledger); money is DECIMAL(18,2).
 * - A reward costs required_units of the programme's unit and is a free menu item, an amount off
 *   (TZS) or a percentage off (with an optional cap); stock and per-customer limits are optional.
 *
 * Additions to the SRS field list (ADR-0020 §20): public_id, description, min_spend,
 * welcome_bonus, birthday_bonus, created_by, lifecycle timestamps; rewards: public_id,
 * max_discount_amount, stock_limit, claimed_count, per_customer_limit, validity_days,
 * sort_order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'loyalty_programs_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('loyalty_programs_public_id_uq');
            $table->string('name', 80);
            $table->text('description')->nullable();
            $table->string('program_type', 20);
            $table->unsignedInteger('earning_rate');
            $table->decimal('spend_unit', 18, 2)->nullable();
            $table->decimal('min_spend', 18, 2)->nullable();
            $table->unsignedInteger('welcome_bonus')->default(0);
            $table->unsignedInteger('birthday_bonus')->default(0);
            $table->unsignedSmallInteger('expiry_days')->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedTinyInteger('live_marker')->storedAs("IF(status IN ('active', 'paused'), 1, NULL)")->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'loyalty_programs_created_by_fk')->nullOnDelete();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'loyalty_programs_tenant_id_uq');
            $table->unique(['tenant_id', 'live_marker'], 'loyalty_programs_live_uq');
            $table->index(['tenant_id', 'status'], 'loyalty_programs_status_ix');
        });

        DB::statement("ALTER TABLE loyalty_programs ADD CONSTRAINT loyalty_programs_chk CHECK (
            program_type IN ('points', 'visits')
            AND status IN ('draft', 'active', 'paused', 'archived')
            AND earning_rate BETWEEN 1 AND 10000
            AND ((program_type = 'points' AND spend_unit IS NOT NULL AND spend_unit >= 1) OR (program_type = 'visits' AND spend_unit IS NULL))
            AND (min_spend IS NULL OR min_spend > 0)
            AND welcome_bonus <= 1000000 AND birthday_bonus <= 1000000
            AND (expiry_days IS NULL OR expiry_days BETWEEN 1 AND 3650)
        )");

        Schema::create('loyalty_program_branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'loyalty_program_branches_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('program_id');
            $table->unsignedBigInteger('branch_id');
            $table->timestamps();

            $table->unique(['program_id', 'branch_id'], 'loyalty_program_branches_uq');
            $table->index(['tenant_id', 'branch_id'], 'loyalty_program_branches_branch_ix');
            $table->foreign(['tenant_id', 'program_id'], 'loyalty_program_branches_program_fk')
                ->references(['tenant_id', 'id'])->on('loyalty_programs')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'branch_id'], 'loyalty_program_branches_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
        });

        Schema::create('loyalty_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'loyalty_rewards_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('loyalty_rewards_public_id_uq');
            $table->unsignedBigInteger('program_id');
            $table->string('name', 80);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('image_id')->nullable();
            $table->unsignedInteger('required_units');
            $table->string('reward_type', 20);
            $table->decimal('reward_value', 18, 2)->nullable();
            $table->decimal('max_discount_amount', 18, 2)->nullable();
            $table->unsignedBigInteger('reward_item_id')->nullable();
            $table->unsignedInteger('stock_limit')->nullable();
            $table->unsignedInteger('claimed_count')->default(0);
            $table->unsignedSmallInteger('per_customer_limit')->nullable();
            $table->unsignedSmallInteger('validity_days')->default(30);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'loyalty_rewards_tenant_id_uq');
            $table->index(['tenant_id', 'program_id', 'status'], 'loyalty_rewards_program_ix');
            $table->foreign(['tenant_id', 'program_id'], 'loyalty_rewards_program_fk')
                ->references(['tenant_id', 'id'])->on('loyalty_programs')->restrictOnDelete();
            $table->foreign(['tenant_id', 'image_id'], 'loyalty_rewards_image_fk')
                ->references(['tenant_id', 'id'])->on('media_assets')->restrictOnDelete();
            $table->foreign(['tenant_id', 'reward_item_id'], 'loyalty_rewards_item_fk')
                ->references(['tenant_id', 'id'])->on('menu_items')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE loyalty_rewards ADD CONSTRAINT loyalty_rewards_chk CHECK (
            status IN ('active', 'inactive', 'archived')
            AND required_units BETWEEN 1 AND 100000000
            AND validity_days BETWEEN 1 AND 365
            AND (stock_limit IS NULL OR claimed_count <= stock_limit)
            AND (per_customer_limit IS NULL OR per_customer_limit BETWEEN 1 AND 1000)
            AND (
                (reward_type = 'free_item' AND reward_item_id IS NOT NULL AND reward_value IS NULL AND max_discount_amount IS NULL)
                OR (reward_type = 'fixed' AND reward_value > 0 AND reward_item_id IS NULL AND max_discount_amount IS NULL)
                OR (reward_type = 'percentage' AND reward_value > 0 AND reward_value <= 100 AND reward_item_id IS NULL
                    AND (max_discount_amount IS NULL OR max_discount_amount > 0))
            )
        )");
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_rewards');
        Schema::dropIfExists('loyalty_program_branches');
        Schema::dropIfExists('loyalty_programs');
    }
};
