<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.7 customers, customer_consents and customer_visits (ADR-0019).
 *
 * - Identity is per restaurant: the same phone number at two restaurants is two customers.
 *   Phone and email are stored encrypted (phone_ciphertext, email_ciphertext) with an HMAC
 *   blind index (phone_hash, email_hash) for exact lookups, unique per restaurant.
 * - Only the birth month and day are kept (no year); birthday_set_at stops a birthday being
 *   added just before claiming a birthday offer.
 * - Customers are never deleted: erasure empties the personal fields and sets erased_at, so
 *   vouchers, visits and events keep their (restricting) foreign keys without the person.
 * - One active consent per customer and type: active_type is the type while not revoked and
 *   NULL afterwards, with a unique key; revoked rows are kept as history.
 * - A visit is recorded by staff with the receipt; one recorded visit per receipt and branch
 *   (active_receipt_key is NULL once reversed, so a corrected visit can be recorded) and one
 *   per idempotency key.
 *
 * Additions to the SRS field list (ADR-0019): customers.phone_hash, phone_ciphertext,
 * email_hash, email_ciphertext, birth_month, birth_day, birthday_set_at (instead of
 * birthday), visit_code_hash, visit_code_expires_at, last_seen_at, erased_at;
 * customer_consents.source; customer_visits.public_id, receipt_key, idempotency_key,
 * source, coupon_redemption_id, reversed_at, reversed_by, reversal_reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'customers_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('customers_public_id_uq');
            $table->string('name', 80)->nullable();
            $table->char('phone_hash', 64)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->text('phone_ciphertext')->nullable();
            $table->char('email_hash', 64)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->text('email_ciphertext')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->unsignedTinyInteger('birth_month')->nullable();
            $table->unsignedTinyInteger('birth_day')->nullable();
            $table->timestamp('birthday_set_at')->nullable();
            $table->string('status', 20)->default('active');
            $table->char('visit_code_hash', 64)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->timestamp('visit_code_expires_at')->nullable();
            $table->timestamp('registered_at');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('erased_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'customers_tenant_id_uq');
            $table->unique(['tenant_id', 'phone_hash'], 'customers_phone_uq');
            $table->unique(['tenant_id', 'email_hash'], 'customers_email_uq');
            $table->unique(['tenant_id', 'visit_code_hash'], 'customers_visit_code_uq');
            $table->index(['tenant_id', 'status', 'registered_at'], 'customers_status_ix');
            $table->index(['tenant_id', 'name'], 'customers_name_ix');
            $table->index(['status', 'last_seen_at'], 'customers_retention_ix');
        });

        DB::statement("ALTER TABLE customers ADD CONSTRAINT customers_state_chk CHECK (
            status IN ('active', 'blocked', 'erased')
            AND (birth_month IS NULL OR birth_month BETWEEN 1 AND 12)
            AND (birth_day IS NULL OR birth_day BETWEEN 1 AND 31)
            AND ((birth_month IS NULL) = (birth_day IS NULL))
            AND (status = 'erased' OR phone_hash IS NOT NULL OR email_hash IS NOT NULL)
            AND ((status = 'erased') = (erased_at IS NOT NULL))
        )");

        Schema::create('customer_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'customer_consents_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->string('consent_type', 20);
            $table->string('policy_version', 20);
            $table->string('source', 20);
            $table->timestamp('granted_at');
            $table->timestamp('revoked_at')->nullable();
            $table->string('active_type', 20)->storedAs('IF(revoked_at IS NULL, consent_type, NULL)')->nullable();
            $table->timestamps();

            $table->unique(['customer_id', 'active_type'], 'customer_consents_active_uq');
            $table->index(['tenant_id', 'consent_type', 'revoked_at'], 'customer_consents_type_ix');
            $table->foreign(['tenant_id', 'customer_id'], 'customer_consents_customer_fk')
                ->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE customer_consents ADD CONSTRAINT customer_consents_chk CHECK (
            consent_type IN ('service', 'marketing')
            AND source IN ('portal', 'staff', 'erasure', 'retention')
            AND (revoked_at IS NULL OR revoked_at >= granted_at)
        )");

        Schema::create('customer_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'customer_visits_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('customer_visits_public_id_uq');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('branch_id');
            $table->foreignId('verified_by')->nullable()->constrained('users', 'id', 'customer_visits_verified_by_fk')->nullOnDelete();
            $table->string('receipt_reference', 40);
            $table->string('receipt_key', 40)->charset('ascii')->collation('ascii_bin');
            $table->decimal('purchase_amount', 18, 2);
            $table->string('source', 20);
            $table->unsignedBigInteger('coupon_redemption_id')->nullable();
            $table->string('idempotency_key', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('status', 20)->default('recorded');
            $table->string('active_receipt_key', 40)->charset('ascii')->collation('ascii_bin')
                ->storedAs("IF(status = 'recorded', receipt_key, NULL)")->nullable();
            $table->timestamp('visited_at');
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users', 'id', 'customer_visits_reversed_by_fk')->nullOnDelete();
            $table->string('reversal_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'branch_id', 'active_receipt_key'], 'customer_visits_receipt_uq');
            $table->unique(['tenant_id', 'idempotency_key'], 'customer_visits_idempotency_uq');
            $table->unique('coupon_redemption_id', 'customer_visits_redemption_uq');
            $table->index(['tenant_id', 'customer_id', 'visited_at'], 'customer_visits_customer_ix');
            $table->index(['tenant_id', 'branch_id', 'visited_at'], 'customer_visits_branch_ix');
            $table->index(['tenant_id', 'visited_at'], 'customer_visits_time_ix');
            $table->foreign(['tenant_id', 'customer_id'], 'customer_visits_customer_fk')
                ->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'branch_id'], 'customer_visits_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'coupon_redemption_id'], 'customer_visits_redemption_fk')
                ->references(['tenant_id', 'id'])->on('coupon_redemptions')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE customer_visits ADD CONSTRAINT customer_visits_chk CHECK (
            purchase_amount > 0
            AND status IN ('recorded', 'reversed')
            AND source IN ('staff', 'redemption')
            AND ((status = 'reversed') = (reversed_at IS NOT NULL))
        )");
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_visits');
        Schema::dropIfExists('customer_consents');
        Schema::dropIfExists('customers');
    }
};
