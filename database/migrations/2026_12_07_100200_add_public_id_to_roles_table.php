<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** roles.public_id (ULID) for role URLs; backfilled for existing system roles (ADR-0013). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->char('public_id', 26)->nullable()->after('id');
        });

        DB::table('roles')->whereNull('public_id')->orderBy('id')->select('id')
            ->each(fn ($row) => DB::table('roles')->where('id', $row->id)->update(['public_id' => (string) Str::ulid()]));

        Schema::table('roles', function (Blueprint $table) {
            $table->unique('public_id', 'roles_public_id_uq');
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropUnique('roles_public_id_uq');
            $table->dropColumn('public_id');
        });
    }
};
