<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campaign QR codes (ADR-0018 §16): qr_codes.campaign_id, reserved in Phase 07, now points
 * at this restaurant's campaign through a composite key. Campaigns are never deleted
 * (archived instead), so the key restricts. Existing codes have no campaign.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qr_codes', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'campaign_id'], 'qr_codes_campaign_fk')
                ->references(['tenant_id', 'id'])->on('campaigns')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('qr_codes', function (Blueprint $table) {
            $table->dropForeign('qr_codes_campaign_fk');
            $table->dropIndex('qr_codes_campaign_fk');
        });
    }
};
