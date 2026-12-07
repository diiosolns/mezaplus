<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.2 employee_invitations (ADR-0013).
 *
 * Only a SHA-256 hash of the token is stored (token_hash, unique). An invitation is
 * single-use (accepted_at), expires (expires_at) and can be revoked (revoked_at).
 * `pending_email` is a stored generated column equal to the email only while the
 * invitation is open, so the unique key allows one open invitation per email and
 * restaurant. The intended roles/branches are kept as JSON id lists and re-validated
 * against the tenant at acceptance; the resulting membership is linked through a
 * composite tenant-aware foreign key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'employee_invitations_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('employee_invitations_public_id_uq');
            $table->string('email', 191);
            $table->string('phone', 20)->nullable();
            $table->string('name', 120)->nullable();
            $table->string('job_title', 100)->nullable();
            $table->char('token_hash', 64)->unique('employee_invitations_token_uq');
            $table->string('branch_scope', 20)->default('selected');
            $table->json('role_ids');
            $table->json('branch_ids');
            $table->foreignId('invited_by')->nullable()->constrained('users', 'id', 'employee_invitations_invited_by_fk')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('last_sent_at')->nullable();
            $table->unsignedSmallInteger('send_count')->default(1);
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users', 'id', 'employee_invitations_accepted_by_fk')->nullOnDelete();
            $table->unsignedBigInteger('membership_id')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users', 'id', 'employee_invitations_revoked_by_fk')->nullOnDelete();
            $table->string('pending_email', 191)->nullable()
                ->storedAs('(case when `accepted_at` is null and `revoked_at` is null then `email` else null end)');
            $table->timestamps();

            $table->unique(['tenant_id', 'pending_email'], 'employee_invitations_open_uq');
            $table->index(['tenant_id', 'created_at'], 'employee_invitations_tenant_created_ix');
            $table->index('email', 'employee_invitations_email_ix');
            $table->foreign(['tenant_id', 'membership_id'], 'employee_invitations_membership_fk')
                ->references(['tenant_id', 'id'])->on('tenant_memberships')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_invitations');
    }
};
