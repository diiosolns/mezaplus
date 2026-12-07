<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.2 employee_profiles: restaurant-specific staff details for one membership.
 * One profile per membership; employee numbers are unique within a restaurant.
 * `phone` is an addition (staff contact at this restaurant, separate from the account).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'employee_profiles_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('membership_id');
            $table->string('employee_number', 30)->nullable();
            $table->string('job_title', 100)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('employment_status', 20)->default('active');
            $table->timestamps();

            $table->unique('membership_id', 'employee_profiles_membership_uq');
            $table->unique(['tenant_id', 'employee_number'], 'employee_profiles_tenant_number_uq');
            $table->index(['tenant_id', 'employment_status'], 'employee_profiles_tenant_status_ix');
            $table->foreign(['tenant_id', 'membership_id'], 'employee_profiles_membership_fk')
                ->references(['tenant_id', 'id'])->on('tenant_memberships')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_profiles');
    }
};
