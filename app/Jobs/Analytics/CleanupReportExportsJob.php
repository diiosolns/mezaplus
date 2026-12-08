<?php

namespace App\Jobs\Analytics;

use App\Services\Analytics\ExportService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Hourly: deletes export files past their 24-hour expiry (ADR-0021 §8, §21). */
class CleanupReportExportsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3300;

    public function handle(ExportService $exports): int
    {
        return $exports->cleanup();
    }
}
