<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.7 loyalty_reward_claims and loyalty_reward_redemptions (ADR-0020 §10–13).
 *
 * - A claim deducts the units at once (claim_transaction_id) and issues a reward voucher: a
 *   10-character code kept as an HMAC (code_hash, unique per restaurant), its last four
 *   characters and an encrypted copy for the member's own page; never in clear.
 * - Status issued → redeemed | expired | void. Expired and voided claims refund the units
 *   (refund_transaction_id). A redeemed claim is reversed by voiding it (with a refund).
 * - One redemption per claim (unique claim_id); idempotency key unique per restaurant.
 *
 * Additions to the SRS field list (ADR-0020 §20): claims: unit_type, code_suffix,
 * code_ciphertext, claim_transaction_id, refund_transaction_id, idempotency_key, branch_id,
 * redeemed_at, voided_at, voided_by, void_reason; redemptions: public_id, receipt_key,
 * purchase_amount, idempotency_key, reversed_at, reversed_by, reversal_reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_reward_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'loyalty_reward_claims_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('loyalty_reward_claims_public_id_uq');
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('reward_id');
            $table->char('code_hash', 64)->charset('ascii')->collation('ascii_bin');
            $table->char('code_suffix', 4)->charset('ascii')->collation('ascii_bin');
            $table->text('code_ciphertext');
            $table->string('unit_type', 10);
            $table->unsignedInteger('units_spent');
            $table->string('status', 20)->default('issued');
            $table->unsignedBigInteger('claim_transaction_id');
            $table->unsignedBigInteger('refund_transaction_id')->nullable();
            $table->string('idempotency_key', 64)->charset('ascii')->collation('ascii_bin');
            $table->timestamp('claimed_at');
            $table->timestamp('expires_at');
            $table->timestamp('redeemed_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users', 'id', 'loyalty_reward_claims_voided_by_fk')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'loyalty_reward_claims_tenant_id_uq');
            $table->unique(['tenant_id', 'code_hash'], 'loyalty_reward_claims_code_uq');
            $table->unique(['tenant_id', 'idempotency_key'], 'loyalty_reward_claims_idempotency_uq');
            $table->unique('claim_transaction_id', 'loyalty_reward_claims_claim_tx_uq');
            $table->unique('refund_transaction_id', 'loyalty_reward_claims_refund_tx_uq');
            $table->index(['tenant_id', 'account_id', 'status'], 'loyalty_reward_claims_account_ix');
            $table->index(['tenant_id', 'reward_id', 'status'], 'loyalty_reward_claims_reward_ix');
            $table->index(['status', 'expires_at'], 'loyalty_reward_claims_expiry_ix');
            $table->foreign(['tenant_id', 'account_id'], 'loyalty_reward_claims_account_fk')
                ->references(['tenant_id', 'id'])->on('loyalty_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'reward_id'], 'loyalty_reward_claims_reward_fk')
                ->references(['tenant_id', 'id'])->on('loyalty_rewards')->restrictOnDelete();
            $table->foreign(['tenant_id', 'claim_transaction_id'], 'loyalty_reward_claims_claim_tx_fk')
                ->references(['tenant_id', 'id'])->on('loyalty_transactions')->restrictOnDelete();
            $table->foreign(['tenant_id', 'refund_transaction_id'], 'loyalty_reward_claims_refund_tx_fk')
                ->references(['tenant_id', 'id'])->on('loyalty_transactions')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE loyalty_reward_claims ADD CONSTRAINT loyalty_reward_claims_chk CHECK (
            units_spent > 0 AND unit_type IN ('points', 'stamps')
            AND status IN ('issued', 'redeemed', 'expired', 'void')
            AND expires_at > claimed_at
            AND (status <> 'redeemed' OR redeemed_at IS NOT NULL)
            AND ((status = 'void') = (voided_at IS NOT NULL))
            AND (status <> 'expired' OR refund_transaction_id IS NOT NULL)
            AND (status IN ('expired', 'void') OR refund_transaction_id IS NULL)
        )");

        Schema::create('loyalty_reward_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'loyalty_reward_redemptions_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('loyalty_reward_redemptions_public_id_uq');
            $table->unsignedBigInteger('claim_id');
            $table->unsignedBigInteger('branch_id');
            $table->foreignId('redeemed_by')->nullable()->constrained('users', 'id', 'loyalty_reward_redemptions_redeemed_by_fk')->nullOnDelete();
            $table->string('receipt_reference', 40);
            $table->string('receipt_key', 40)->charset('ascii')->collation('ascii_bin');
            $table->decimal('purchase_amount', 18, 2)->nullable();
            $table->string('idempotency_key', 64)->charset('ascii')->collation('ascii_bin');
            $table->timestamp('redeemed_at');
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users', 'id', 'loyalty_reward_redemptions_reversed_by_fk')->nullOnDelete();
            $table->string('reversal_reason', 255)->nullable();
            $table->timestamps();

            $table->unique('claim_id', 'loyalty_reward_redemptions_claim_uq');
            $table->unique(['tenant_id', 'idempotency_key'], 'loyalty_reward_redemptions_idempotency_uq');
            $table->index(['tenant_id', 'branch_id', 'redeemed_at'], 'loyalty_reward_redemptions_branch_ix');
            $table->foreign(['tenant_id', 'claim_id'], 'loyalty_reward_redemptions_claim_fk')
                ->references(['tenant_id', 'id'])->on('loyalty_reward_claims')->restrictOnDelete();
            $table->foreign(['tenant_id', 'branch_id'], 'loyalty_reward_redemptions_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE loyalty_reward_redemptions ADD CONSTRAINT loyalty_reward_redemptions_chk CHECK (
            (purchase_amount IS NULL OR purchase_amount > 0)
            AND ((reversed_at IS NULL) = (reversal_reason IS NULL))
        )');
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_reward_redemptions');
        Schema::dropIfExists('loyalty_reward_claims');
    }
};
