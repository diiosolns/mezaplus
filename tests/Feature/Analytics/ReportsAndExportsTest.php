<?php

namespace Tests\Feature\Analytics;

use App\Enums\Analytics\ExportFormat;
use App\Exceptions\Analytics\ReportRejected;
use App\Jobs\Analytics\CleanupReportExportsJob;
use App\Models\Analytics\ReportExport;
use App\Models\Audit\ActivityLog;
use App\Services\Analytics\ExportService;
use App\Services\Analytics\ReportService;
use App\Services\Analytics\ReportSummary;
use App\Services\Analytics\ReportTables;
use App\Support\Export\CsvWriter;
use App\Support\Export\PdfTableWriter;
use App\Support\Export\XlsxWriter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ADR-0021 §5–8, §20, §22: the reports page and exports are limited by permission, plan
 * feature and branch scope; exports are protected against formula injection and large ones
 * are queued into private storage for their requester only.
 */
class ReportsAndExportsTest extends TestCase
{
    use BuildsAnalytics, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 07:00:00', 'UTC'));
        Storage::fake('local');
    }

    /** A restaurant with two branches and scans at both (2 at the primary, 3 at the second). */
    private function twoBranches(string $slug): array
    {
        $live = $this->livePortal($slug);
        $r = $live['r'];
        $second = $this->addBranch($r->tenant, 'Mlimani');
        $qr = $this->tableCode($live);
        $this->scanAt($r, $qr->id, now());
        $this->scanAt($r, $qr->id, now());
        foreach (range(1, 3) as $i) {
            $this->scanAt($r, $qr->id, now(), null, $second);
        }
        $this->aggregate($r, '2026-12-01');

        return [$r, $second, $live];
    }

    private function filters($r, $user, array $input = [])
    {
        return app(ReportService::class)->filters($r->tenant->fresh(), $user, $input);
    }

    private function rejected(string $reason, \Closure $call): void
    {
        try {
            $call();
            $this->fail('Expected '.$reason);
        } catch (ReportRejected $e) {
            $this->assertSame($reason, $e->reason);
        }
    }

    public function test_the_reports_page_shows_figures_and_their_definitions_to_permitted_staff_only(): void
    {
        [$r] = $this->twoBranches('rp-page');

        $this->actingAs($r->owner)->get($this->tenantUrl($r->tenant, 'reports'))
            ->assertOk()
            ->assertSee('QR scans')
            ->assertSee('A QR scan or a portal session is never a visit.')
            ->assertSee('Verified purchase value')
            ->assertDontSee('Revenue');
        $this->actingAs($r->owner)->get($this->tenantUrl($r->tenant, 'dashboard'))->assertOk()->assertSee('How your restaurant is doing');

        $waiter = $this->addMember($r->tenant, 'waiter')->user;
        $this->actingAs($waiter)->get($this->tenantUrl($r->tenant, 'reports'))->assertForbidden();
        $this->actingAs($waiter)->get($this->tenantUrl($r->tenant, 'dashboard'))->assertOk()->assertDontSee('How your restaurant is doing');

        $other = $this->livePortal('rp-other')['r'];
        $this->actingAs($other->owner)->get($this->tenantUrl($r->tenant, 'reports'))->assertNotFound();
    }

    public function test_dates_are_limited_by_plan_and_range(): void
    {
        [$r] = $this->twoBranches('rp-dates');

        $default = $this->filters($r, $r->owner);
        $this->assertSame(['2026-11-02', '2026-12-01'], [$default->from, $default->to]);
        $this->assertSame('2026-12-01', $this->filters($r, $r->owner, ['from' => '2026-12-01', 'to' => '2027-01-31'])->to, 'no future days');
        $this->rejected('dates', fn () => $this->filters($r, $r->owner, ['from' => '2026-12-01', 'to' => '2026-11-01']));
        $this->rejected('dates', fn () => $this->filters($r, $r->owner, ['from' => '2025-01-01', 'to' => '2026-12-01']));
        $this->assertSame('2026-01-01', $this->filters($r, $r->owner, ['from' => '2026-01-01', 'to' => '2026-03-01'])->from, 'advanced: older history');

        $this->setFeature($r, 'analytics.advanced', false);
        $this->assertSame('2026-09-03', $this->filters($r, $r->owner, ['from' => '2026-09-03'])->from);
        $this->rejected('plan', fn () => $this->filters($r, $r->owner, ['from' => '2026-09-02']));
        $this->rejected('plan', fn () => app(ReportTables::class)->build($r->tenant->fresh(), $this->filters($r, $r->owner), 'branches'));
        $this->rejected('plan', fn () => app(ReportTables::class)->build($r->tenant->fresh(), $this->filters($r, $r->owner), 'staff'));
    }

    public function test_branch_limited_staff_only_see_their_branches(): void
    {
        [$r, $second] = $this->twoBranches('rp-branch');
        $manager = $this->limitToBranches($this->addMember($r->tenant, 'branch_manager'), [$second])->user;

        $mine = $this->filters($r, $manager);
        $this->assertSame([$second->id], $mine->branchIds);
        $summary = app(ReportSummary::class)->build($r->tenant->fresh(), $mine);
        $this->assertSame(3, (int) $summary['scans']);

        $whole = app(ReportSummary::class)->build($r->tenant->fresh(), $this->filters($r, $r->owner));
        $this->assertSame(5, (int) $whole['scans']);
        $this->assertSame(2, (int) app(ReportSummary::class)->build($r->tenant->fresh(), $this->filters($r, $r->owner, ['branches' => [$r->branch->public_id]]))['scans']);

        $this->rejected('branch', fn () => $this->filters($r, $manager, ['branches' => [$r->branch->public_id]]));
        $this->rejected('branch', fn () => $this->filters($r, $r->owner, ['branches' => ['01HZZZZZZZZZZZZZZZZZZZZZZZ']]));
        // The outstanding loyalty balance is restaurant-wide: not shown to branch-limited staff.
        $this->assertNull(app(ReportService::class)->loyalty($r->tenant->fresh(), $mine)['outstanding'] ?? null);

        // A campaign of another restaurant is unknown here.
        $other = $this->livePortal('rp-branch-other')['r'];
        $foreign = $this->published($other);
        $this->rejected('campaign', fn () => $this->filters($r, $r->owner, ['campaign' => $foreign->public_id]));

        $this->actingAs($manager)->get($this->tenantUrl($r->tenant, 'reports'))->assertOk()->assertSee('All my branches');
    }

    public function test_csv_export_downloads_now_with_formula_protection_and_is_audited(): void
    {
        $live = $this->livePortal('rp-csv');
        $r = $live['r'];
        $campaign = $this->published($r, ['name' => '=HYPERLINK("http://evil.example","x")']);
        $this->claim($r, $campaign);
        $this->aggregate($r, '2026-12-01');

        $response = $this->actingAs($r->owner)->post($this->tenantUrl($r->tenant, 'reports/export'), ['report' => 'campaigns', 'format' => 'csv']);
        $response->assertOk();
        $this->assertStringContainsString('rp-csv-campaigns-2026-11-02-2026-12-01.csv', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('no-store, private', $response->headers->get('Cache-Control'));
        $csv = (string) file_get_contents($response->baseResponse->getFile()->getPathname());
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('"\'=HYPERLINK(""http://evil.example"",""x"")"', $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
        $this->assertTrue(ActivityLog::query()->where('tenant_id', $r->tenant->id)->where('action', 'report.exported')->exists());
    }

    public function test_exports_need_the_plan_feature_and_the_permission(): void
    {
        [$r] = $this->twoBranches('rp-perm');

        $analyst = $this->addMember($r->tenant, 'analyst')->user;
        $this->actingAs($analyst)->post($this->tenantUrl($r->tenant, 'reports/export'), ['report' => 'daily', 'format' => 'csv'])->assertOk();
        // The subscription history also needs subscription.view.
        $this->actingAs($analyst)->from($this->tenantUrl($r->tenant, 'reports'))
            ->post($this->tenantUrl($r->tenant, 'reports/export'), ['report' => 'subscription', 'format' => 'csv'])
            ->assertRedirect()->assertSessionHasErrors('export');

        $marketing = $this->addMember($r->tenant, 'marketing_manager')->user;
        $this->actingAs($marketing)->post($this->tenantUrl($r->tenant, 'reports/export'), ['report' => 'daily', 'format' => 'csv'])->assertForbidden();

        $this->actingAs($r->owner)->from($this->tenantUrl($r->tenant, 'reports'))
            ->post($this->tenantUrl($r->tenant, 'reports/export'), ['report' => 'daily', 'format' => 'docx'])
            ->assertSessionHasErrors('export');
    }

    public function test_exports_are_refused_on_a_plan_without_them(): void
    {
        [$r] = $this->twoBranches('rp-plan');
        $this->setFeature($r, 'reports.export', false);

        $this->actingAs($r->owner)->from($this->tenantUrl($r->tenant, 'reports'))
            ->post($this->tenantUrl($r->tenant, 'reports/export'), ['report' => 'daily', 'format' => 'csv'])
            ->assertRedirect()->assertSessionHasErrors('export');
        $this->actingAs($r->owner)->get($this->tenantUrl($r->tenant, 'reports'))->assertOk()->assertSee('Exports are included in the Business and Premium plans.');
        $this->assertFalse(ActivityLog::query()->where('tenant_id', $r->tenant->id)->where('action', 'report.exported')->exists());
    }

    public function test_large_exports_are_queued_private_to_the_requester_and_cleaned_up(): void
    {
        [$r] = $this->twoBranches('rp-queue');
        config(['operations.export_sync_rows' => 10]);

        $this->actingAs($r->owner)->from($this->tenantUrl($r->tenant, 'reports'))
            ->post($this->tenantUrl($r->tenant, 'reports/export'), ['report' => 'daily', 'format' => 'xlsx'])
            ->assertRedirect()->assertSessionHas('status');
        $export = ReportExport::query()->where('tenant_id', $r->tenant->id)->sole();
        $this->assertSame('ready', $export->status->value);
        $this->assertSame(30, $export->row_count);
        Storage::disk('local')->assertExists($export->file_path);
        $this->assertStringStartsWith('exports/'.$r->tenant->id.'/', $export->file_path);

        // PDF is not queued: too many rows.
        $this->actingAs($r->owner)->from($this->tenantUrl($r->tenant, 'reports'))
            ->post($this->tenantUrl($r->tenant, 'reports/export'), ['report' => 'daily', 'format' => 'pdf'])
            ->assertSessionHasErrors('export');

        $url = $this->tenantUrl($r->tenant, 'reports/exports/'.$export->public_id);
        $download = $this->actingAs($r->owner)->get($url);
        $download->assertOk();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($download->baseResponse->getFile()->getPathname()));
        $this->assertNotFalse($zip->locateName('xl/worksheets/sheet1.xml'));
        $zip->close();
        $this->assertTrue(ActivityLog::query()->where('tenant_id', $r->tenant->id)->where('action', 'report.downloaded')->exists());

        // Another manager of the same restaurant cannot fetch it.
        $manager = $this->addMember($r->tenant, 'manager')->user;
        $this->actingAs($manager)->get($url)->assertNotFound();

        // After 24 hours the file is deleted and the link stops working.
        $this->travel(25)->hours();
        dispatch(new CleanupReportExportsJob);
        Storage::disk('local')->assertMissing($export->file_path);
        $this->assertSame('expired', $export->fresh()->status->value);
        $this->actingAs($r->owner)->get($url)->assertNotFound();
    }

    public function test_a_queued_export_fails_if_the_requester_lost_access_meanwhile(): void
    {
        [$r] = $this->twoBranches('rp-lost');
        config(['operations.export_sync_rows' => 10, 'queue.default' => 'database']);
        $analyst = $this->addMember($r->tenant, 'analyst');

        $result = app(ExportService::class)->export($r->tenant->fresh(), $analyst->user, 'daily', ExportFormat::Csv, $this->filters($r, $analyst->user));
        $this->assertSame('queued', $result['type']);
        $this->limitToBranches($analyst, [$r->branch]);

        app(ExportService::class)->run($result['export']->fresh());

        $export = $result['export']->fresh();
        $this->assertSame('failed', $export->status->value);
        $this->assertNull($export->file_path);
    }

    public function test_writers_neutralise_formulas_and_produce_valid_files(): void
    {
        foreach (['=1+1', '+1', '-A1', '@SUM(A1)', "\tx", "\rx"] as $danger) {
            $this->assertSame("'".$danger, CsvWriter::cell($danger));
        }
        foreach (['-5', '-1200.50', '-1,200', '1,200', '12', 'Pilau', ''] as $safe) {
            $this->assertSame($safe, CsvWriter::cell($safe));
        }
        $this->assertSame('-3', CsvWriter::cell(-3));
        $this->assertSame('', CsvWriter::cell(null));

        $dir = sys_get_temp_dir();
        $xlsx = tempnam($dir, 'x');
        $writer = new XlsxWriter;
        $writer->open($xlsx, 'Mama <Ntilie> & Co', ['Name', 'Value']);
        $writer->row(['=cmd|"/c calc"', '1200']);
        $writer->row(['Chai & <b>', '-5']);
        $writer->close();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($xlsx));
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringContainsString('&apos;=cmd|&quot;/c calc&quot;', $sheet);
        $this->assertStringContainsString('Chai &amp; &lt;b&gt;', $sheet);
        $this->assertStringContainsString('<v>-5</v>', $sheet);
        $this->assertNotFalse(simplexml_load_string($sheet));

        $pdf = tempnam($dir, 'p');
        $writer = new PdfTableWriter('2026-11-01 to 2026-11-30', 100);
        $writer->open($pdf, 'Mama — Daily figures', ['Date', 'Scans']);
        foreach (range(1, 80) as $i) {
            $writer->row(['2026-11-'.str_pad((string) min($i, 30), 2, '0', STR_PAD_LEFT), (string) $i]);
        }
        $writer->close();
        $content = (string) file_get_contents($pdf);
        $this->assertStringStartsWith('%PDF-', $content);
        $this->assertStringContainsString('%%EOF', $content);
        @unlink($xlsx);
        @unlink($pdf);
    }

    public function test_staff_activity_and_branch_comparison_need_advanced_analytics_and_respect_branches(): void
    {
        [$r, $second] = $this->twoBranches('rp-staff');
        $owner = $r->owner;

        $rows = app(ReportTables::class)->build($r->tenant->fresh(), $this->filters($r, $owner), 'branches')['rows'];
        $this->assertCount(2, $rows);

        $manager = $this->limitToBranches($this->addMember($r->tenant, 'branch_manager'), [$second])->user;
        $rows = app(ReportTables::class)->build($r->tenant->fresh(), $this->filters($r, $manager), 'branches')['rows'];
        $this->assertCount(1, $rows);
        $this->assertSame('Mlimani', $rows[0][0]);

        $this->actingAs($owner)->get($this->tenantUrl($r->tenant, 'reports').'?report=staff')->assertOk()->assertSee('Staff member');
    }
}
