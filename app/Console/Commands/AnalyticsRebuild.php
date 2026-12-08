<?php

namespace App\Console\Commands;

use App\Jobs\Analytics\AggregateAnalyticsJob;
use App\Models\Tenancy\Tenant;
use App\Services\Analytics\AnalyticsService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Recompute analytics_daily for a range of restaurant days (ADR-0021 §3). Safe to repeat:
 * every day is rewritten as a whole. Visitor ids older than 90 days are gone, so unique
 * visitors for older days come out lower than they were; the command warns about it.
 */
class AnalyticsRebuild extends Command
{
    protected $signature = 'analytics:rebuild {from : First day, YYYY-MM-DD} {to : Last day, YYYY-MM-DD} {--tenant= : Restaurant slug (default: all)}';

    protected $description = 'Recompute daily analytics for a date range';

    public function handle(AnalyticsService $analytics): int
    {
        $from = self::date($this->argument('from'));
        $to = self::date($this->argument('to'));
        if ($from === null || $to === null) {
            $this->error('Dates must be YYYY-MM-DD.');

            return self::INVALID;
        }
        if ($from->gt($to) || $from->diffInDays($to) > 3660) {
            $this->error('The range must run forward and cover at most ten years.');

            return self::INVALID;
        }
        $tenantId = null;
        if ($this->option('tenant') !== null) {
            $tenantId = Tenant::query()->where('slug', $this->option('tenant'))->value('id');
            if ($tenantId === null) {
                $this->error('Unknown restaurant.');

                return self::INVALID;
            }
        }
        if ($from->lt(CarbonImmutable::now()->subDays((int) config('qr.visitor_days', 90)))) {
            $this->warn('Visitor ids older than '.config('qr.visitor_days', 90).' days are deleted: unique visitors for those days will be recomputed lower.');
        }
        $dates = [];
        for ($d = $from; $d->lte($to); $d = $d->addDay()) {
            $dates[] = $d->format('Y-m-d');
        }
        try {
            $result = AggregateAnalyticsJob::run($analytics, fn () => $dates, $tenantId === null ? null : (int) $tenantId);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("Rebuilt {$result['days']} restaurant days for {$result['tenants']} restaurants ({$result['rows']} rows).");

        return self::SUCCESS;
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
