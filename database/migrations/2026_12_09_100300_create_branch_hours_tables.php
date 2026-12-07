<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.3 branch_hours and branch_hour_exceptions. Times are local wall-clock times in the
 * restaurant's timezone (tenants.timezone); closes_at <= opens_at means the period runs past
 * midnight into the next day (ADR-0015). A day may have several periods; a day with no row is
 * closed. One exception per branch and date replaces that date's regular hours.
 * day_of_week is ISO-8601: 1 = Monday ... 7 = Sunday.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'branch_hours_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedTinyInteger('day_of_week');
            $table->time('opens_at')->nullable();
            $table->time('closes_at')->nullable();
            $table->boolean('is_closed')->default(false);
            $table->timestamps();

            $table->index(['tenant_id', 'branch_id', 'day_of_week'], 'branch_hours_branch_day_ix');
            $table->foreign(['tenant_id', 'branch_id'], 'branch_hours_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->cascadeOnDelete();
        });

        Schema::create('branch_hour_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'branch_hour_exceptions_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->char('public_id', 26)->unique('branch_hour_exceptions_public_id_uq');
            $table->date('date');
            $table->time('opens_at')->nullable();
            $table->time('closes_at')->nullable();
            $table->boolean('is_closed')->default(false);
            $table->string('note', 120)->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'date'], 'branch_hour_exceptions_branch_date_uq');
            $table->index(['tenant_id', 'branch_id', 'date'], 'branch_hour_exceptions_tenant_branch_ix');
            $table->foreign(['tenant_id', 'branch_id'], 'branch_hour_exceptions_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_hour_exceptions');
        Schema::dropIfExists('branch_hours');
    }
};
