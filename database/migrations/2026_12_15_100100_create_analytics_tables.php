<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.5 analytics_daily, plus report_exports and scheduled_task_runs (ADR-0021).
 *
 * - analytics_daily holds one value per restaurant, local day, metric, branch and dimension.
 *   branch_id NULL is the restaurant-wide total (computed directly, not summed, so unique
 *   visitors stay correct); branch_key is the generated "0 or branch id" so the unique key
 *   also covers the totals. A day is always rewritten as a whole (delete + insert in one
 *   transaction), so re-running the aggregation gives the same rows.
 * - report_exports tracks queued exports: the file sits in private storage and only the
 *   requester can download it until expires_at.
 * - scheduled_task_runs keeps the last run of every scheduled task for the health screen.
 *
 * Additions to the SRS field list (ADR-0021): analytics_daily.branch_key, computed_at;
 * the report_exports and scheduled_task_runs tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_daily', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'analytics_daily_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('branch_key')->storedAs('IFNULL(branch_id, 0)');
            $table->date('metric_date');
            $table->string('metric_code', 40)->charset('ascii')->collation('ascii_bin');
            $table->string('dimension_key', 40)->charset('ascii')->collation('ascii_bin')->default('');
            $table->decimal('metric_value', 18, 2);
            $table->timestamp('computed_at');

            $table->unique(['tenant_id', 'metric_date', 'metric_code', 'branch_key', 'dimension_key'], 'analytics_daily_uq');
            $table->index(['tenant_id', 'metric_code', 'metric_date'], 'analytics_daily_metric_ix');
            $table->index(['metric_code', 'metric_date'], 'analytics_daily_platform_ix');
            $table->foreign(['tenant_id', 'branch_id'], 'analytics_daily_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
        });

        Schema::create('report_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants', 'id', 'report_exports_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('report_exports_public_id_uq');
            $table->foreignId('user_id')->constrained('users', 'id', 'report_exports_user_fk')->cascadeOnDelete();
            $table->string('report', 40);
            $table->string('format', 10);
            $table->json('filters');
            $table->string('status', 20)->default('queued');
            $table->unsignedInteger('row_count')->nullable();
            $table->string('file_path', 191)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['user_id', 'created_at'], 'report_exports_user_ix');
            $table->index(['status', 'expires_at'], 'report_exports_expiry_ix');
        });

        DB::statement("ALTER TABLE report_exports ADD CONSTRAINT report_exports_chk CHECK (
            format IN ('csv', 'xlsx', 'pdf')
            AND status IN ('queued', 'running', 'ready', 'failed', 'expired')
            AND (status <> 'ready' OR (file_path IS NOT NULL AND completed_at IS NOT NULL))
        )");

        Schema::create('scheduled_task_runs', function (Blueprint $table) {
            $table->id();
            $table->string('task', 80)->unique('scheduled_task_runs_task_uq');
            $table->unsignedInteger('expected_every_minutes');
            $table->timestamp('last_started_at')->nullable();
            $table->timestamp('last_finished_at')->nullable();
            $table->string('last_status', 20)->nullable();
            $table->unsignedInteger('last_duration_ms')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_task_runs');
        Schema::dropIfExists('report_exports');
        Schema::dropIfExists('analytics_daily');
    }
};
