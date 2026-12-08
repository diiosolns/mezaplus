<?php

namespace Tests\Feature\Analytics;

use App\DTOs\Tenancy\TenantRegistrationResult;
use App\Models\Tenancy\Branch;
use App\Services\Analytics\AnalyticsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Loyalty\BuildsLoyalty;

/** Shared set-up for the Phase 11 analytics tests (ADR-0021). */
trait BuildsAnalytics
{
    use BuildsLoyalty;

    /** A browser (visitor session) of this restaurant; returns its id. */
    protected function visitor(TenantRegistrationResult $r): int
    {
        return (int) DB::table('visitor_sessions')->insertGetId([
            'tenant_id' => $r->tenant->id, 'public_id' => (string) Str::ulid(), 'device_type' => 'mobile',
            'first_seen_at' => now(), 'last_seen_at' => now(), 'expires_at' => now()->addDays(90),
        ]);
    }

    protected function scanAt(TenantRegistrationResult $r, int $qrId, CarbonImmutable|string $at, ?int $visitor = null, ?Branch $branch = null): void
    {
        DB::table('qr_scan_events')->insert([
            'tenant_id' => $r->tenant->id, 'qr_code_id' => $qrId, 'branch_id' => ($branch ?? $r->branch)->id,
            'visitor_id' => $visitor, 'device_type' => 'mobile', 'scanned_at' => CarbonImmutable::parse($at)->utc(),
        ]);
    }

    protected function eventAt(TenantRegistrationResult $r, string $type, CarbonImmutable|string $at, ?int $visitor = null, ?Branch $branch = null, ?string $subjectType = null, ?int $subjectId = null): void
    {
        DB::table('engagement_events')->insert([
            'tenant_id' => $r->tenant->id, 'visitor_id' => $visitor, 'branch_id' => $branch?->id, 'event_type' => $type,
            'subject_type' => $subjectType, 'subject_id' => $subjectId, 'occurred_at' => CarbonImmutable::parse($at)->utc(),
        ]);
    }

    protected function aggregate(TenantRegistrationResult $r, string $date): int
    {
        return app(AnalyticsService::class)->aggregateDaily($r->tenant->fresh(), $date);
    }

    /** One stored figure ('0' when no row: only non-zero values are stored). */
    protected function figure(TenantRegistrationResult $r, string $date, string $code, string $dim = '', ?Branch $branch = null): string
    {
        $value = DB::table('analytics_daily')->where('tenant_id', $r->tenant->id)->where('metric_date', $date)
            ->where('metric_code', $code)->where('dimension_key', $dim)
            ->when($branch === null, fn ($q) => $q->whereNull('branch_id'), fn ($q) => $q->where('branch_id', $branch->id))
            ->value('metric_value');

        return $value === null ? '0' : $this->plain($value);
    }

    /** Stored values are DECIMAL(18,2): counts read "3", amounts keep their cents ("20000.50"). */
    protected function plain(mixed $value): string
    {
        return preg_replace('/\.00$/', '', (string) $value) ?? '';
    }

    /** @return array<string, string> "branch|code|dim" => value */
    protected function storedRows(TenantRegistrationResult $r, string $date): array
    {
        return DB::table('analytics_daily')->where('tenant_id', $r->tenant->id)->where('metric_date', $date)
            ->orderBy('id')->get()
            ->mapWithKeys(fn ($row) => [($row->branch_id ?? '-').'|'.$row->metric_code.'|'.$row->dimension_key => $this->plain($row->metric_value)])
            ->sortKeys()->all();
    }
}
