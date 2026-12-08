<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.7 loyalty_accounts, loyalty_transactions, loyalty_point_lots and
 * loyalty_point_allocations (ADR-0020 §3–9, §14, §18–19).
 *
 * Invariants (checked by LoyaltyLedgerService::reconcile):
 * - The ledger is append-only: rows are inserted, never updated or deleted.
 * - account balance (points_balance or stamps_balance) = SUM(transactions.amount) for that unit
 *   = SUM(lots.remaining_points) for that unit, and is never negative (CHECK).
 * - Every credit (earn, bonus, positive adjust, refund to a new lot) creates one lot
 *   (earning_transaction_id unique). For every transaction:
 *   amount = SUM(its allocations) + original_points of the lot it created (if any).
 * - lot.remaining_points = original_points + SUM(allocations on the lot), 0..original; an
 *   expired lot has remaining 0 and expired_at set, so a unit is spent or expired only once.
 * - Each transaction has a unique idempotency key per restaurant. System keys are derived from
 *   the source (earn:visit:{id}, expire:lot:{id}, claim:{id}, ...), so a source counts once.
 *   A transaction is reversed at most once (reverses_id unique).
 *
 * The "points" columns of lots and allocations count the programme's unit (points or stamps;
 * unit_type says which), so both programme types share one expiry mechanism (ADR-0020 §7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'loyalty_accounts_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('loyalty_accounts_public_id_uq');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('program_id');
            $table->char('membership_number', 8)->charset('ascii')->collation('ascii_bin');
            $table->bigInteger('points_balance')->default(0);
            $table->bigInteger('stamps_balance')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamp('enrolled_at');
            $table->timestamp('welcome_bonus_at')->nullable();
            $table->unsignedSmallInteger('birthday_bonus_year')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'loyalty_accounts_tenant_id_uq');
            $table->unique(['tenant_id', 'customer_id', 'program_id'], 'loyalty_accounts_customer_uq');
            $table->unique(['tenant_id', 'membership_number'], 'loyalty_accounts_number_uq');
            $table->index(['tenant_id', 'program_id', 'status'], 'loyalty_accounts_program_ix');
            $table->foreign(['tenant_id', 'customer_id'], 'loyalty_accounts_customer_fk')
                ->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'program_id'], 'loyalty_accounts_program_fk')
                ->references(['tenant_id', 'id'])->on('loyalty_programs')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE loyalty_accounts ADD CONSTRAINT loyalty_accounts_chk CHECK (
            points_balance >= 0 AND stamps_balance >= 0
            AND status IN ('active', 'closed')
            AND ((status = 'closed') = (closed_at IS NOT NULL))
        )");

        Schema::create('loyalty_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'loyalty_transactions_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('loyalty_transactions_public_id_uq');
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('transaction_type', 20);
            $table->string('unit_type', 10);
            $table->bigInteger('amount');
            $table->bigInteger('balance_after');
            $table->string('source_type', 30);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedBigInteger('reverses_id')->nullable();
            $table->string('idempotency_key', 80)->charset('ascii')->collation('ascii_bin');
            $table->string('reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'loyalty_transactions_created_by_fk')->nullOnDelete();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->nullable();

            $table->unique(['tenant_id', 'id'], 'loyalty_transactions_tenant_id_uq');
            $table->unique(['tenant_id', 'idempotency_key'], 'loyalty_transactions_idempotency_uq');
            $table->unique('reverses_id', 'loyalty_transactions_reverses_uq');
            $table->index(['account_id', 'id'], 'loyalty_transactions_account_ix');
            $table->index(['tenant_id', 'source_type', 'source_id'], 'loyalty_transactions_source_ix');
            $table->index(['tenant_id', 'transaction_type', 'occurred_at'], 'loyalty_transactions_type_ix');
            $table->foreign(['tenant_id', 'account_id'], 'loyalty_transactions_account_fk')
                ->references(['tenant_id', 'id'])->on('loyalty_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'branch_id'], 'loyalty_transactions_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'reverses_id'], 'loyalty_transactions_reverses_fk')
                ->references(['tenant_id', 'id'])->on('loyalty_transactions')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE loyalty_transactions ADD CONSTRAINT loyalty_transactions_chk CHECK (
            amount <> 0 AND balance_after >= 0
            AND unit_type IN ('points', 'stamps')
            AND (
                (transaction_type IN ('earn', 'bonus') AND amount > 0)
                OR (transaction_type IN ('claim', 'expire', 'forfeit', 'reverse') AND amount < 0)
                OR (transaction_type = 'refund' AND amount > 0)
                OR transaction_type = 'adjust'
            )
            AND (transaction_type <> 'reverse' OR reverses_id IS NOT NULL)
        )");

        Schema::create('loyalty_point_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'loyalty_point_lots_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('earning_transaction_id');
            $table->string('unit_type', 10);
            $table->unsignedBigInteger('original_points');
            $table->unsignedBigInteger('remaining_points');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'loyalty_point_lots_tenant_id_uq');
            $table->unique('earning_transaction_id', 'loyalty_point_lots_earning_uq');
            $table->index(['account_id', 'unit_type', 'remaining_points'], 'loyalty_point_lots_account_ix');
            $table->index(['expires_at', 'remaining_points'], 'loyalty_point_lots_expiry_ix');
            $table->foreign(['tenant_id', 'account_id'], 'loyalty_point_lots_account_fk')
                ->references(['tenant_id', 'id'])->on('loyalty_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'earning_transaction_id'], 'loyalty_point_lots_earning_fk')
                ->references(['tenant_id', 'id'])->on('loyalty_transactions')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE loyalty_point_lots ADD CONSTRAINT loyalty_point_lots_chk CHECK (
            original_points > 0 AND remaining_points <= original_points
            AND unit_type IN ('points', 'stamps')
            AND (expired_at IS NULL OR remaining_points = 0)
        )");

        Schema::create('loyalty_point_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'loyalty_point_allocations_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('transaction_id');
            $table->unsignedBigInteger('point_lot_id');
            $table->bigInteger('points');
            $table->timestamp('created_at')->nullable();

            $table->unique(['transaction_id', 'point_lot_id'], 'loyalty_point_allocations_uq');
            $table->index('point_lot_id', 'loyalty_point_allocations_lot_ix');
            $table->foreign(['tenant_id', 'transaction_id'], 'loyalty_point_allocations_transaction_fk')
                ->references(['tenant_id', 'id'])->on('loyalty_transactions')->restrictOnDelete();
            $table->foreign(['tenant_id', 'point_lot_id'], 'loyalty_point_allocations_lot_fk')
                ->references(['tenant_id', 'id'])->on('loyalty_point_lots')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE loyalty_point_allocations ADD CONSTRAINT loyalty_point_allocations_chk CHECK (points <> 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_point_allocations');
        Schema::dropIfExists('loyalty_point_lots');
        Schema::dropIfExists('loyalty_transactions');
        Schema::dropIfExists('loyalty_accounts');
    }
};
