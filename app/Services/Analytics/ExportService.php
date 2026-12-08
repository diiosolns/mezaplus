<?php

namespace App\Services\Analytics;

use App\DTOs\Analytics\ReportFilters;
use App\Enums\Analytics\ExportFormat;
use App\Enums\Analytics\ExportStatus;
use App\Exceptions\Analytics\ReportRejected;
use App\Jobs\Analytics\GenerateReportExportJob;
use App\Models\Analytics\ReportExport;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Services\Audit\AuditService;
use App\Services\Billing\FeatureAccessService;
use App\Support\Export\CsvWriter;
use App\Support\Export\PdfTableWriter;
use App\Support\Export\TableWriter;
use App\Support\Export\XlsxWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Report exports (ADR-0021 §5, §7, §8).
 *
 * - Allowed only with the plan feature reports.export AND the permission reports.export
 *   (the subscription report also needs subscription.view); checked again when a queued
 *   export runs. Filters are the member's own, already limited to their branches.
 * - Up to config('operations.export_sync_rows') rows download straight away. Larger CSV and
 *   Excel exports are queued: the file is written to private storage and only the requester
 *   can download it, until it expires (24 hours); a cleanup job deletes it. PDF is limited to
 *   the immediate size.
 * - Aggregates only; every export and download is audited.
 */
class ExportService
{
    public function __construct(
        private readonly ReportTables $tables,
        private readonly TenantAccessService $access,
        private readonly FeatureAccessService $features,
        private readonly AuditService $audit,
    ) {}

    public function allowed(Tenant $tenant, User $user, string $report = 'daily'): bool
    {
        try {
            $this->authorize($tenant, $user, $report);

            return true;
        } catch (ReportRejected) {
            return false;
        }
    }

    public function authorize(Tenant $tenant, User $user, string $report): void
    {
        if (! $this->features->enabled($tenant, 'reports.export')) {
            throw new ReportRejected('plan', __('Exports are not included in your plan.'));
        }
        if (! $this->access->can($user, 'reports.export', $tenant)) {
            throw new ReportRejected('forbidden', __('You do not have permission to export reports.'));
        }
        if ($report === 'subscription' && ! $this->access->can($user, 'subscription.view', $tenant)) {
            throw new ReportRejected('forbidden', __('You do not have permission to see the subscription history.'));
        }
    }

    /**
     * Either a finished file to send now, or a queued export.
     *
     * @return array{type: 'file', path: string, name: string, mime: string}|array{type: 'queued', export: ReportExport}
     */
    public function export(Tenant $tenant, User $user, string $report, ExportFormat $format, ReportFilters $filters): array
    {
        $this->authorize($tenant, $user, $report);
        if ($format === ExportFormat::Xlsx && ! class_exists(\ZipArchive::class)) {
            throw new ReportRejected('format', __('Excel export is not available on this server. Choose CSV or PDF.'));
        }
        $rows = $this->tables->rowCount($tenant, $filters, $report);
        $syncLimit = (int) config('operations.export_sync_rows', 5000);
        if ($rows > (int) config('operations.export_max_rows', 200000)) {
            throw new ReportRejected('size', __('This export is too large. Choose a shorter period.'));
        }

        if ($rows <= $syncLimit) {
            $path = (string) tempnam(sys_get_temp_dir(), 'mzr');
            $count = $this->write($tenant, $filters, $report, $format, $path);
            $this->audit->record('report.exported', null, ['report' => $report, 'format' => $format->value, 'rows' => $count] + $this->auditFilters($filters), $tenant->id, $user);

            return ['type' => 'file', 'path' => $path, 'name' => self::fileName($tenant, $report, $filters, $format), 'mime' => $format->mimeType()];
        }

        if ($format === ExportFormat::Pdf) {
            throw new ReportRejected('size', __('PDF exports are limited to :rows rows. Choose CSV or Excel, or a shorter period.', ['rows' => number_format($syncLimit)]));
        }
        $pending = ReportExport::query()->where('user_id', $user->id)->whereIn('status', [ExportStatus::Queued->value, ExportStatus::Running->value])->count();
        if ($pending >= 3) {
            throw new ReportRejected('busy', __('You already have exports in progress. Wait for them to finish.'));
        }

        $export = DB::transaction(function () use ($tenant, $user, $report, $format, $filters, $rows): ReportExport {
            $export = new ReportExport;
            $export->forceFill([
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'report' => $report,
                'format' => $format,
                'filters' => $filters->toArray(),
                'status' => ExportStatus::Queued,
                'row_count' => $rows,
                'expires_at' => now()->addHours((int) config('operations.export_hours', 24)),
            ])->save();
            $this->audit->record('report.export_queued', $export, ['report' => $report, 'format' => $format->value, 'rows' => $rows] + $this->auditFilters($filters), $tenant->id, $user);
            GenerateReportExportJob::dispatch($export->id, $tenant->id)->afterCommit();

            return $export;
        });

        return ['type' => 'queued', 'export' => $export];
    }

    /** Runs a queued export (from GenerateReportExportJob). */
    public function run(ReportExport $export): void
    {
        if ($export->status !== ExportStatus::Queued) {
            return;
        }
        $export->forceFill(['status' => ExportStatus::Running])->save();
        $tenant = Tenant::query()->findOrFail($export->tenant_id);
        $user = User::query()->find($export->user_id);
        $disk = Storage::disk((string) config('operations.export_disk', 'local'));
        $relative = 'exports/'.$tenant->id.'/'.$export->public_id.'.'.$export->format->value;
        $temp = (string) tempnam(sys_get_temp_dir(), 'mzr');
        try {
            if ($user === null) {
                throw new ReportRejected('forbidden', 'The requester no longer exists.');
            }
            // Permission, plan and branch scope may have changed since the request.
            $this->authorize($tenant, $user, $export->report);
            $membership = $this->access->membershipFor($user, $tenant);
            $allowed = $membership === null ? [] : $this->access->branchIds($membership);
            $f = $export->filters;
            $branches = $f['branches'] ?? null;
            if ($allowed !== null && ($branches === null || array_diff($branches, $allowed) !== [])) {
                throw new ReportRejected('branch', 'Branch access changed.');
            }
            $filters = new ReportFilters((string) $f['from'], (string) $f['to'], $branches, $f['campaign'] ?? null);
            $count = $this->write($tenant, $filters, $export->report, $export->format, $temp);
            $stream = fopen($temp, 'rb');
            $disk->put($relative, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
            $export->forceFill([
                'status' => ExportStatus::Ready,
                'row_count' => $count,
                'file_path' => $relative,
                'file_size' => (int) filesize($temp),
                'completed_at' => now(),
                'error' => null,
            ])->save();
        } catch (Throwable $e) {
            $disk->delete($relative);
            $export->forceFill([
                'status' => ExportStatus::Failed,
                'error' => $e instanceof ReportRejected ? mb_substr($e->getMessage(), 0, 250) : 'The export could not be created.',
                'completed_at' => now(),
            ])->save();
            if (! $e instanceof ReportRejected) {
                report($e);
            }
        } finally {
            @unlink($temp);
        }
    }

    /**
     * The requester's own ready export, audited. Anyone else (even an owner of the same
     * restaurant) gets nothing.
     *
     * @return array{path: string, name: string, mime: string}
     */
    public function download(Tenant $tenant, User $user, ReportExport $export): array
    {
        if ($export->user_id !== $user->id || $export->tenant_id !== $tenant->id || ! $export->downloadable()) {
            throw new ReportRejected('not_found', __('This export is not available.'));
        }
        $this->authorize($tenant, $user, $export->report);
        $disk = Storage::disk((string) config('operations.export_disk', 'local'));
        if (! $disk->exists((string) $export->file_path)) {
            throw new ReportRejected('not_found', __('This export is not available.'));
        }
        $this->audit->record('report.downloaded', $export, ['report' => $export->report, 'format' => $export->format->value], $tenant->id, $user);
        $f = $export->filters;

        return ['path' => $disk->path((string) $export->file_path),
            'name' => self::fileName($tenant, $export->report, new ReportFilters((string) $f['from'], (string) $f['to']), $export->format),
            'mime' => $export->format->mimeType()];
    }

    /** Deletes expired export files; returns how many. */
    public function cleanup(): int
    {
        $disk = Storage::disk((string) config('operations.export_disk', 'local'));
        $done = 0;
        ReportExport::query()->where('expires_at', '<', now())->where('status', '<>', ExportStatus::Expired->value)
            ->orderBy('id')->chunkById(200, function ($exports) use ($disk, &$done): void {
                foreach ($exports as $export) {
                    if ($export->file_path !== null) {
                        $disk->delete($export->file_path);
                    }
                    $export->forceFill(['status' => ExportStatus::Expired, 'file_path' => null])->save();
                    $done++;
                }
            });

        return $done;
    }

    private function write(Tenant $tenant, ReportFilters $filters, string $report, ExportFormat $format, string $path): int
    {
        $table = $this->tables->build($tenant, $filters, $report);
        $title = $tenant->name.' — '.ReportTables::label($report);
        $writer = $this->writer($format, $filters, $tenant);
        $writer->open($path, $title, $table['headings']);
        foreach ($table['rows'] as $row) {
            $writer->row($row);
        }
        $writer->close();

        return count($table['rows']);
    }

    private function writer(ExportFormat $format, ReportFilters $filters, Tenant $tenant): TableWriter
    {
        return match ($format) {
            ExportFormat::Csv => new CsvWriter,
            ExportFormat::Xlsx => new XlsxWriter,
            ExportFormat::Pdf => new PdfTableWriter(
                __(':from to :to', ['from' => $filters->from, 'to' => $filters->to]).' · '
                .($filters->wholeRestaurant() ? __('Whole restaurant') : __(':count branches', ['count' => count($filters->branchIds ?? [])]))
                .' · '.__('Times in :zone', ['zone' => $tenant->timezone]),
                (int) config('operations.export_sync_rows', 5000),
            ),
        };
    }

    public static function fileName(Tenant $tenant, string $report, ReportFilters $filters, ExportFormat $format): string
    {
        return sprintf('%s-%s-%s-%s.%s', $tenant->slug, $report, $filters->from, $filters->to, $format->value);
    }

    /** @return array<string, mixed> */
    private function auditFilters(ReportFilters $filters): array
    {
        return ['from' => $filters->from, 'to' => $filters->to, 'branches' => $filters->branchIds, 'campaign' => $filters->campaignId];
    }
}
