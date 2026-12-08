<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.6 coupons, coupon_redemptions and coupon_redemption_reversals (ADR-0018).
 *
 * - A voucher code is never stored in clear: code_hash (HMAC, unique per restaurant) finds
 *   it, code_suffix (last 4 characters) identifies it in staff lists, code_ciphertext
 *   (encrypted with the application key) lets the holder see it again. The holder's private
 *   link carries a random token stored only as access_token_hash.
 * - One redemption per coupon (unique coupon_id); one redemption per idempotency key per
 *   restaurant, so a repeated or replayed request cannot redeem twice.
 * - customer_id gets its foreign key in Phase 09 (customers). visitor_id is set to null when
 *   an expired visitor session is cleaned up.
 *
 * Additions to the SRS field list (ADR-0018 §19): coupons.access_token_hash,
 * code_ciphertext, branch_id (where it was claimed), redeemed_at, voided_at;
 * coupon_redemptions.public_id, campaign_id, idempotency_key, eligible_amount,
 * qualifying_items, receipt_key, reversed_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'coupons_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('campaign_id');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->foreignId('visitor_id')->nullable()->constrained('visitor_sessions', 'id', 'coupons_visitor_fk')->nullOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->char('public_id', 26)->unique('coupons_public_id_uq');
            $table->char('code_hash', 64)->charset('ascii')->collation('ascii_bin');
            $table->char('code_suffix', 4)->charset('ascii')->collation('ascii_bin');
            $table->text('code_ciphertext');
            $table->char('access_token_hash', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('status', 20)->default('claimed');
            $table->timestamp('claimed_at');
            $table->timestamp('expires_at');
            $table->timestamp('redeemed_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'coupons_tenant_id_uq');
            $table->unique(['tenant_id', 'code_hash'], 'coupons_code_hash_uq');
            $table->index(['tenant_id', 'campaign_id', 'status'], 'coupons_campaign_status_ix');
            $table->index(['status', 'expires_at'], 'coupons_status_expiry_ix');
            $table->foreign(['tenant_id', 'campaign_id'], 'coupons_campaign_fk')
                ->references(['tenant_id', 'id'])->on('campaigns')->restrictOnDelete();
            $table->foreign(['tenant_id', 'branch_id'], 'coupons_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE coupons ADD CONSTRAINT coupons_status_chk CHECK (
            status IN ('claimed', 'redeemed', 'expired', 'void')
            AND expires_at > claimed_at
            AND ((status = 'redeemed') = (redeemed_at IS NOT NULL) OR status = 'void')
        )");

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'coupon_redemptions_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('coupon_redemptions_public_id_uq');
            $table->unsignedBigInteger('coupon_id');
            $table->unsignedBigInteger('campaign_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->foreignId('redeemed_by')->nullable()->constrained('users', 'id', 'coupon_redemptions_redeemed_by_fk')->nullOnDelete();
            $table->decimal('purchase_amount', 18, 2);
            $table->decimal('eligible_amount', 18, 2);
            $table->decimal('discount_amount', 18, 2);
            $table->string('receipt_reference', 40);
            $table->string('receipt_key', 40)->charset('ascii')->collation('ascii_bin');
            $table->json('qualifying_items')->nullable();
            $table->string('idempotency_key', 64)->charset('ascii')->collation('ascii_bin');
            $table->timestamp('redeemed_at');
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();

            $table->unique('coupon_id', 'coupon_redemptions_coupon_uq');
            $table->unique(['tenant_id', 'idempotency_key'], 'coupon_redemptions_idempotency_uq');
            $table->unique(['tenant_id', 'id'], 'coupon_redemptions_tenant_id_uq');
            $table->index(['tenant_id', 'branch_id', 'receipt_key'], 'coupon_redemptions_receipt_ix');
            $table->index(['tenant_id', 'campaign_id', 'redeemed_at'], 'coupon_redemptions_campaign_ix');
            $table->index(['tenant_id', 'redeemed_at'], 'coupon_redemptions_time_ix');
            $table->foreign(['tenant_id', 'coupon_id'], 'coupon_redemptions_coupon_fk')
                ->references(['tenant_id', 'id'])->on('coupons')->restrictOnDelete();
            $table->foreign(['tenant_id', 'campaign_id'], 'coupon_redemptions_campaign_fk')
                ->references(['tenant_id', 'id'])->on('campaigns')->restrictOnDelete();
            $table->foreign(['tenant_id', 'branch_id'], 'coupon_redemptions_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE coupon_redemptions ADD CONSTRAINT coupon_redemptions_amounts_chk CHECK (
            purchase_amount > 0 AND eligible_amount >= 0 AND eligible_amount <= purchase_amount
            AND discount_amount > 0 AND discount_amount <= purchase_amount
        )');

        Schema::create('coupon_redemption_reversals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'coupon_redemption_reversals_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('redemption_id');
            $table->string('reason', 255);
            $table->foreignId('reversed_by')->nullable()->constrained('users', 'id', 'coupon_redemption_reversals_by_fk')->nullOnDelete();
            $table->timestamp('reversed_at');
            $table->timestamps();

            $table->unique('redemption_id', 'coupon_redemption_reversals_redemption_uq');
            $table->foreign(['tenant_id', 'redemption_id'], 'coupon_redemption_reversals_redemption_fk')
                ->references(['tenant_id', 'id'])->on('coupon_redemptions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_redemption_reversals');
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('coupons');
    }
};
