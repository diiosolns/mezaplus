<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The customer_id columns reserved in Phases 07–08 now point at this restaurant's customer
 * through a composite key (ADR-0019 §9): visitor_sessions, qr_scan_events, engagement_events,
 * coupons and coupon_redemptions. Customers are never deleted (erasure empties them), so the
 * keys restrict.
 *
 * Before adding the keys the migration checks the existing data: before Phase 09 nothing
 * wrote customer_id, so every value must be NULL or name a customer of the same restaurant.
 * If not, it stops without changing anything and names the table.
 */
return new class extends Migration
{
    private const TABLES = ['visitor_sessions', 'qr_scan_events', 'engagement_events', 'coupons', 'coupon_redemptions'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            $orphans = DB::table($name)->whereNotNull('customer_id')
                ->whereNotExists(fn ($q) => $q->from('customers')
                    ->whereColumn('customers.id', $name.'.customer_id')
                    ->whereColumn('customers.tenant_id', $name.'.tenant_id'))
                ->count();
            if ($orphans > 0) {
                throw new RuntimeException("{$name} has {$orphans} customer_id value(s) without a customer of the same restaurant; fix them before migrating.");
            }
        }

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->foreign(['tenant_id', 'customer_id'], $name.'_customer_fk')
                    ->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropForeign($name.'_customer_fk');
                $table->dropIndex($name.'_customer_fk');
            });
        }
    }
};
