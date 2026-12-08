<?php

namespace App\Jobs\Analytics;

use App\Jobs\Concerns\TenantAware;
use App\Models\Analytics\ReportExport;
use App\Services\Analytics\ExportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Builds one large export into private storage (ADR-0021 §8). */
class GenerateReportExportJob implements ShouldQueue
{
    use Queueable, TenantAware;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $exportId, int $tenantId)
    {
        $this->captureTenant($tenantId);
    }

    public function handle(ExportService $exports): void
    {
        $export = ReportExport::query()->where('tenant_id', $this->tenantId)->find($this->exportId);
        if ($export !== null) {
            $exports->run($export);
        }
    }
}
