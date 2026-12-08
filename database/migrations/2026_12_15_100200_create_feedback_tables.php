<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.8 customer_feedback, feedback_responses and review_links (ADR-0021 §9–12).
 *
 * - Feedback is private to the restaurant. Anyone may leave it; a signed-in customer's
 *   feedback carries customer_id. dedupe_key (HMAC of the visitor or customer, branch and
 *   local day) is unique per restaurant: one submission per person, branch and day. Without
 *   a visitor cookie (DNT/GPC) and without a customer it is NULL and only the IP rate limit
 *   applies.
 * - Erasure keeps the rating but empties the comment and the customer link is kept only as
 *   the restricting key to the erased (empty) customer row.
 * - Review links are plain https links per restaurant or branch, shown to every submitter
 *   whatever the rating (no review gating, no rewards for reviews).
 *
 * Additions to the SRS field list (ADR-0021): customer_feedback.public_id, visitor_id,
 * qr_code_id, wants_reply, locale, dedupe_key, read_at, responded_at, hidden_at, hidden_by,
 * hidden_reason, comment_erased_at; feedback_responses.public_id, notified_at;
 * review_links.public_id, label, sort_order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'customer_feedback_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('customer_feedback_public_id_uq');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->foreignId('visitor_id')->nullable()->constrained('visitor_sessions', 'id', 'customer_feedback_visitor_fk')->nullOnDelete();
            $table->foreignId('qr_code_id')->nullable()->constrained('qr_codes', 'id', 'customer_feedback_qr_fk')->nullOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->boolean('wants_reply')->default(false);
            $table->string('locale', 5);
            $table->string('status', 20)->default('new');
            $table->char('dedupe_key', 64)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->foreignId('hidden_by')->nullable()->constrained('users', 'id', 'customer_feedback_hidden_by_fk')->nullOnDelete();
            $table->string('hidden_reason', 255)->nullable();
            $table->timestamp('comment_erased_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'customer_feedback_tenant_id_uq');
            $table->unique(['tenant_id', 'dedupe_key'], 'customer_feedback_dedupe_uq');
            $table->index(['tenant_id', 'status', 'submitted_at'], 'customer_feedback_status_ix');
            $table->index(['tenant_id', 'branch_id', 'submitted_at'], 'customer_feedback_branch_ix');
            $table->index(['tenant_id', 'customer_id'], 'customer_feedback_customer_ix');
            $table->foreign(['tenant_id', 'branch_id'], 'customer_feedback_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id'], 'customer_feedback_customer_fk')
                ->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE customer_feedback ADD CONSTRAINT customer_feedback_chk CHECK (
            rating BETWEEN 1 AND 5
            AND status IN ('new', 'read', 'responded', 'hidden', 'archived')
            AND ((status = 'hidden') = (hidden_at IS NOT NULL))
            AND (wants_reply = 0 OR customer_id IS NOT NULL)
        )");

        Schema::create('feedback_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'feedback_responses_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('feedback_responses_public_id_uq');
            $table->unsignedBigInteger('feedback_id');
            $table->foreignId('user_id')->nullable()->constrained('users', 'id', 'feedback_responses_user_fk')->nullOnDelete();
            $table->text('response');
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'feedback_id'], 'feedback_responses_feedback_ix');
            $table->foreign(['tenant_id', 'feedback_id'], 'feedback_responses_feedback_fk')
                ->references(['tenant_id', 'id'])->on('customer_feedback')->restrictOnDelete();
        });

        Schema::create('review_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'review_links_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('review_links_public_id_uq');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('provider', 20);
            $table->string('label', 60)->nullable();
            $table->string('url', 500);
            $table->string('status', 20)->default('active');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'status', 'sort_order'], 'review_links_status_ix');
            $table->foreign(['tenant_id', 'branch_id'], 'review_links_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE review_links ADD CONSTRAINT review_links_chk CHECK (
            provider IN ('google', 'tripadvisor', 'facebook', 'other')
            AND status IN ('active', 'inactive')
            AND url LIKE 'https://%'
        )");
    }

    public function down(): void
    {
        Schema::dropIfExists('review_links');
        Schema::dropIfExists('feedback_responses');
        Schema::dropIfExists('customer_feedback');
    }
};
