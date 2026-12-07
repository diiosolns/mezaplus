<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.3 restaurant_tables. Table numbers are unique per branch (SRS §07 index note
 * "tenant + branch + table number"); the utf8mb4 unicode collation makes the comparison
 * case-insensitive ("t4" = "T4"). A branch with tables cannot be deleted (restrict).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_tables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'restaurant_tables_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->char('public_id', 26)->unique('restaurant_tables_public_id_uq');
            $table->string('table_number', 20);
            $table->string('name', 60)->nullable();
            $table->unsignedTinyInteger('capacity')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['tenant_id', 'branch_id', 'table_number'], 'restaurant_tables_number_uq');
            $table->unique(['tenant_id', 'id'], 'restaurant_tables_tenant_id_uq');
            $table->index(['tenant_id', 'branch_id', 'status'], 'restaurant_tables_branch_status_ix');
            $table->foreign(['tenant_id', 'branch_id'], 'restaurant_tables_branch_fk')
                ->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_tables');
    }
};
