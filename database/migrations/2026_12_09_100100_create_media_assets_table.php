<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.3 media_assets: images uploaded by a restaurant (ADR-0015). Files are stored
 * re-encoded on a private disk under tenants/{tenant public id}/media/; this row is the
 * only way to reach them. Additions to the SRS fields: public_id, purpose, width, height
 * and checksum (SHA-256 of the stored file).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'media_assets_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('media_assets_public_id_uq');
            $table->string('purpose', 20);
            $table->string('disk', 20);
            $table->string('path', 191)->unique('media_assets_path_uq');
            $table->string('mime_type', 50);
            $table->unsignedInteger('size');
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->char('checksum', 64);
            $table->string('alt_text', 255)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users', 'id', 'media_assets_uploaded_by_fk')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'media_assets_tenant_id_uq');
            $table->index(['tenant_id', 'purpose', 'created_at'], 'media_assets_tenant_purpose_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_assets');
    }
};
