<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.8 customer_verification_challenges and notification_logs, and the customer
 * sessions of the portal (ADR-0019).
 *
 * - A challenge never stores the code or the address in clear: code_hash is an HMAC bound to
 *   the challenge, destination_hash the blind index of the address, destination_ciphertext the
 *   encrypted address (needed to create the customer on confirmation), destination_hint a
 *   masked form for the confirmation page. binding_hash ties the challenge to the browser that
 *   asked for it (a random secret in an HttpOnly cookie). Rows are removed a day after they
 *   expire.
 * - customer_sessions: one row per signed-in browser; only the hash of the cookie token is
 *   stored. Sessions end when idle, at an absolute expiry, on sign-out or on erasure.
 * - notification_logs: what was sent, to whom (type and id) and the outcome, never the code or
 *   the message; the address only masked. The SRS notification_templates table is not created:
 *   message texts are part of the application in English and Swahili (ADR-0019).
 *
 * Additions to the SRS field list (ADR-0019): challenges.public_id, channel, destination_hash,
 * destination_ciphertext and destination_hint (instead of destination), binding_hash, invalidated_at;
 * notification_logs.purpose, destination_hint, provider, error; the customer_sessions table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_verification_challenges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'customer_challenges_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('customer_challenges_public_id_uq');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('channel', 10);
            $table->char('destination_hash', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('destination_hint', 60);
            $table->text('destination_ciphertext');
            $table->char('code_hash', 64)->charset('ascii')->collation('ascii_bin');
            $table->char('binding_hash', 64)->charset('ascii')->collation('ascii_bin');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('invalidated_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'destination_hash', 'created_at'], 'customer_challenges_destination_ix');
            $table->index('expires_at', 'customer_challenges_expires_ix');
            $table->foreign(['tenant_id', 'customer_id'], 'customer_challenges_customer_fk')
                ->references(['tenant_id', 'id'])->on('customers')->cascadeOnDelete();
        });

        DB::statement("ALTER TABLE customer_verification_challenges ADD CONSTRAINT customer_challenges_chk CHECK (
            channel IN ('email', 'sms') AND attempts <= 20 AND expires_at > created_at
        )");

        Schema::create('customer_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'customer_sessions_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->char('token_hash', 64)->charset('ascii')->collation('ascii_bin')->unique('customer_sessions_token_uq');
            $table->timestamp('created_at');
            $table->timestamp('last_used_at');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();

            $table->index(['tenant_id', 'customer_id'], 'customer_sessions_customer_ix');
            $table->index('expires_at', 'customer_sessions_expires_ix');
            $table->foreign(['tenant_id', 'customer_id'], 'customer_sessions_customer_fk')
                ->references(['tenant_id', 'id'])->on('customers')->cascadeOnDelete();
        });

        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants', 'id', 'notification_logs_tenant_fk')->restrictOnDelete();
            $table->string('recipient_type', 20);
            $table->unsignedBigInteger('recipient_id')->nullable();
            $table->string('channel', 10);
            $table->string('purpose', 40);
            $table->string('destination_hint', 60)->nullable();
            $table->string('status', 10);
            $table->string('provider', 30)->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('created_at');

            $table->index(['tenant_id', 'created_at'], 'notification_logs_tenant_time_ix');
            $table->index('created_at', 'notification_logs_time_ix');
        });

        DB::statement("ALTER TABLE notification_logs ADD CONSTRAINT notification_logs_chk CHECK (
            channel IN ('email', 'sms') AND status IN ('sent', 'failed', 'skipped')
            AND ((status = 'sent') = (sent_at IS NOT NULL))
        )");
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
        Schema::dropIfExists('customer_sessions');
        Schema::dropIfExists('customer_verification_challenges');
    }
};
