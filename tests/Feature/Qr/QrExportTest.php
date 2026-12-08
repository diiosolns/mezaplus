<?php

namespace Tests\Feature\Qr;

use App\Enums\Restaurant\MediaPurpose;
use App\Services\Qr\QRCodeService;
use App\Services\Restaurant\RestaurantProfileService;
use App\Services\Restaurant\TableService;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Exports decode back to the printed URL (ADR-0017 decision 14): PNG directly, SVG through
 * rsvg-convert and PDF through pdftoppm, as a phone camera would see the printed page.
 */
class QrExportTest extends TestCase
{
    use BuildsPortal, RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->dir = sys_get_temp_dir().'/qr-export-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        @rmdir($this->dir);
        parent::tearDown();
    }

    /**
     * Reads the code as a phone would, at any orientation. chillerlan's reader fails to locate
     * about 1 in 70 valid symbols (random tokens) in its finder/alignment step; the same images
     * are read by zxing-cpp and by chillerlan itself once rotated. The decoded text must still
     * equal the expected URL exactly; if no orientation reads, the first error is thrown.
     */
    private function decode(string $png): string
    {
        $first = null;
        $image = null;
        foreach ([0, 90, 180, 270] as $degrees) {
            if ($degrees === 0) {
                $blob = $png;
            } else {
                $image ??= imagecreatefromstring($png);
                ob_start();
                imagepng(imagerotate($image, $degrees, 0xFFFFFF));
                $blob = (string) ob_get_clean();
            }
            try {
                return (string) (new QRCode(new QROptions))->readFromBlob($blob)->data;
            } catch (\Throwable $e) {
                $first ??= $e;
            }
        }

        throw $first;
    }

    private function requireTool(string $tool): void
    {
        if (trim((string) shell_exec('command -v '.escapeshellarg($tool))) === '') {
            $this->markTestSkipped("$tool is not installed (CI installs it).");
        }
    }

    /** @return list<string> rendered PNG pages */
    private function rasterisePdf(string $pdf, int $dpi = 150): array
    {
        file_put_contents($this->dir.'/in.pdf', $pdf);
        exec('pdftoppm -r '.$dpi.' -png '.escapeshellarg($this->dir.'/in.pdf').' '.escapeshellarg($this->dir.'/page'), $out, $code);
        $this->assertSame(0, $code, 'pdftoppm failed');
        $pages = glob($this->dir.'/page*.png') ?: [];
        sort($pages, SORT_NATURAL);

        return $pages;
    }

    private function withLogo(array $live): void
    {
        $r = $live['r'];
        $this->inTenant($r->tenant, fn () => app(RestaurantProfileService::class)->replaceImage(MediaPurpose::Logo, $this->photo(400, 400), $r->owner));
        app()->forgetScopedInstances();
    }

    public function test_png_svg_and_pdf_downloads_decode_to_the_scan_url(): void
    {
        $live = $this->livePortal('qr-export');
        $r = $live['r'];
        $this->withLogo($live);
        $code = $this->qr($r, ['type' => 'table', 'branch' => $r->branch->public_id, 'table' => $live['table']->public_id,
            'design' => ['foreground' => '#1a3d2e', 'logo' => true, 'label' => 'Karibu', 'caption' => true]]);
        $url = $code->url();
        $base = $this->tenantUrl($r->tenant, 'qr-codes/'.$code->public_id.'/download');
        $this->actingAs($r->owner);

        foreach ([512, 1024, 2048] as $size) {
            $png = $this->get($base.'?format=png&size='.$size)->assertOk()
                ->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff')->getContent();
            $this->assertSame($size, getimagesizefromstring($png)[0]);
            $this->assertSame($url, $this->decode($png), "PNG $size");
        }
        $this->assertStringContainsString('attachment', (string) $this->get($base.'?format=png')->headers->get('Content-Disposition'));

        $svg = $this->get($base.'?format=svg')->assertOk()->assertHeader('Content-Type', 'image/svg+xml')->getContent();
        $this->assertStringNotContainsString('<script', $svg);
        $this->assertStringContainsString('<image ', $svg, 'the logo is embedded');
        $this->requireTool('rsvg-convert');
        file_put_contents($this->dir.'/c.svg', $svg);
        exec('rsvg-convert -w 1200 -o '.escapeshellarg($this->dir.'/svg.png').' '.escapeshellarg($this->dir.'/c.svg'), $o, $rc);
        $this->assertSame(0, $rc);
        $this->assertSame($url, $this->decode((string) file_get_contents($this->dir.'/svg.png')), 'SVG');

        $this->requireTool('pdftoppm');
        foreach (['a6', 'a5'] as $paper) {
            $pdf = $this->get($base.'?format=pdf&paper='.$paper)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
            $this->assertStringStartsWith('%PDF-', $pdf);
            $pages = $this->rasterisePdf($pdf);
            $this->assertCount(1, $pages);
            $this->assertSame($url, $this->decode((string) file_get_contents($pages[0])), "PDF $paper");
            array_map('unlink', $pages);
        }
        $text = (string) shell_exec('pdftotext '.escapeshellarg($this->dir.'/in.pdf').' - 2>/dev/null');
        if ($text !== '') {
            $this->assertStringContainsString('Karibu', $text);
            $this->assertStringContainsString('Mama Portal', $text);
        }
    }

    public function test_the_branch_sheet_prints_every_active_table_code_and_each_decodes(): void
    {
        $this->requireTool('pdftoppm');
        $live = $this->livePortal('qr-sheet');
        $r = $live['r'];
        $this->inTenant($r->tenant, fn () => app(TableService::class)->createRange($r->branch, 2, 7, 'T', null, $r->owner));
        $this->inTenant($r->tenant, fn () => app(QRCodeService::class)->generateForTables($r->branch, null, $r->owner));
        $codes = $this->inTenant($r->tenant, fn () => \App\Models\Qr\QrCode::query()->with('table')->get()->keyBy(fn ($c) => $c->table->table_number));
        $this->assertCount(7, $codes);
        $this->inTenant($r->tenant, fn () => app(QRCodeService::class)->deactivate($codes['T7'], $r->owner));

        $pdf = $this->actingAs($r->owner)->get($this->tenantUrl($r->tenant, 'branches/'.$r->branch->public_id.'/qr-sheet'))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        // 300 dpi: at 150 dpi a cropped cell is small enough that the decoder occasionally fails on some tokens.
        $pages = $this->rasterisePdf($pdf, 300);
        $this->assertCount(1, $pages, 'six active codes fit one A4 page');

        // Crop each of the 2 x 3 cells and decode it: every active table, in natural order.
        $page = imagecreatefrompng($pages[0]);
        [$w, $h] = [imagesx($page), imagesy($page)];
        $found = [];
        for ($row = 0; $row < 3; $row++) {
            for ($col = 0; $col < 2; $col++) {
                $cell = imagecrop($page, ['x' => intdiv($w * $col, 2), 'y' => intdiv($h * $row, 3), 'width' => intdiv($w, 2), 'height' => intdiv($h, 3)]);
                ob_start();
                imagepng($cell);
                $found[] = $this->decode((string) ob_get_clean());
            }
        }
        $expected = array_map(fn ($n) => $codes[$n]->url(), ['T1', 'T2', 'T3', 'T4', 'T5', 'T6']);
        $this->assertSame($expected, $found);
    }
}
