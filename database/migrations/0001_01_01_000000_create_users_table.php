<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Identity baseline (SRS §07.2 users) plus Laravel password reset and session tables.
 *
 * Conventions: unsigned BIGINT primary key, ULID public identifier, explicit lengths on
 * indexed strings (utf8mb4: 191 chars = 764 bytes, within every supported InnoDB limit),
 * short index names, UTC timestamps.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique('users_public_id_uq');
            $table->string('name', 120);
            $table->string('email', 191)->unique('users_email_uq');
            $table->string('phone', 20)->nullable()->unique('users_phone_uq');
            $table->string('password');
            $table->string('status', 20)->default('active')->index('users_status_ix');
            $table->string('locale', 5)->nullable();
            $table->string('theme', 10)->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email', 191)->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id', 128)->primary();
            $table->foreignId('user_id')->nullable()->index('sessions_user_ix');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index('sessions_activity_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
