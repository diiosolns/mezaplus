<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two-factor sign-in with an authenticator app (SRS §12 "optional owner MFA", ADR-0022 §1).
 * Additive: four nullable columns, no existing data changes.
 *
 * - two_factor_secret: the TOTP secret, encrypted with APP_KEY.
 * - two_factor_recovery_codes: encrypted JSON list of keyed hashes of the unused recovery codes.
 * - two_factor_confirmed_at: set once the first code from the app was accepted; NULL = not enrolled.
 * - two_factor_last_step: the last accepted 30-second time step, so a code is never accepted twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable()->after('remember_token');
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
            $table->unsignedBigInteger('two_factor_last_step')->nullable()->after('two_factor_confirmed_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_step']);
        });
    }
};
