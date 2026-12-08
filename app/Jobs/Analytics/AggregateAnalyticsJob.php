<?php

namespace App\Jobs\Analytics;

use App\Models\Tenancy\Tenant;
use App\Services\Analytics\AnalyticsService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * SRS §13 hourly analytics (ADR-0021 §3): recomputes today and yesterday (restaurant time)
 * for every restaurant that is not archived. Each day is rewritten as a whole, so running it
 * again gives the same rows. One restaurant failing does not stop the others; the job then
 * fails at the end so the health screen shows it.
 */
class AggregateAnalyticsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3300;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public readonly int $days = 2) {}

    /** @return array{tenants: int, days: int, rows: int, failed: int} */
    public function handle(AnalyticsService $analytics): array
    {
        return self::run($analytics, fn (Tenant $tenant): array => AnalyticsService::recentDates($tenant, $this->days));
    }

    /**
     * @param  \Closure(Tenant): list<string>  $dates
     * @return array{tenants: int, days: int, rows: int, failed: int}
     */
    public static function run(AnalyticsService $analytics, \Closure $dates, ?int $tenantId = null): array
    {
        $result = ['tenants' => 0, 'days' => 0, 'rows' => 0, 'failed' => 0];
        $query = Tenant::query()->where('status', '<>', 'archived')->orderBy('id');
        if ($tenantId !== null) {
            $query->whereKey($tenantId);
        }
        $query->chunkById(100, function ($tenants) use ($analytics, $dates, &$result): void {
            foreach ($tenants as $tenant) {
                $result['tenants']++;
                foreach ($dates($tenant) as $date) {
                    try {
                        $result['rows'] += $analytics->aggregateDaily($tenant, $date);
                        $result['days']++;
                    } catch (Throwable $e) {
                        $result['failed']++;
                        Log::error('analytics.aggregate_failed', ['tenant_id' => $tenant->id, 'date' => $date, 'error' => $e->getMessage()]);
                        report($e);
                    }
                }
            }
        });
        if ($result['failed'] > 0) {
            throw new RuntimeException("Analytics aggregation failed for {$result['failed']} restaurant days.");
        }

        return $result;
    }
}
