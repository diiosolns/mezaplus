<?php

namespace App\Jobs\Analytics;

use App\Models\Tenancy\Tenant;
use App\Services\Analytics\AnalyticsService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * SRS §13 GenerateDailyAnalyticsJob (ADR-0021 §3): finalises the last three restaurant days
 * and also recomputes any older day changed since the previous run (a reversal, hidden or
 * erased feedback), so late corrections reach the reports.
 */
class GenerateDailyAnalyticsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 82800;

    public int $tries = 1;

    public int $timeout = 3600;

    /** @return array{tenants: int, days: int, rows: int, failed: int} */
    public function handle(AnalyticsService $analytics): array
    {
        $since = CarbonImmutable::now()->subHours(26);

        return AggregateAnalyticsJob::run($analytics, function (Tenant $tenant) use ($analytics, $since): array {
            $dates = array_merge(AnalyticsService::recentDates($tenant, 3), $analytics->datesChangedSince($tenant, $since));
            $dates = array_values(array_unique($dates));
            sort($dates);

            return $dates;
        });
    }
}
