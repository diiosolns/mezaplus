<?php

namespace Tests\Feature\Qr;

use App\Enums\Qr\DeviceType;
use App\Exceptions\Qr\QrRuleViolation;
use App\Jobs\Qr\CleanupExpiredVisitorSessionsJob;
use App\Models\Qr\QrScanEvent;
use App\Models\Qr\VisitorSession;
use App\Services\Qr\QrDesign;
use App\Services\Qr\QrMatrixEncoder;
use App\Support\Pdf\PdfDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Visitor clean-up, device classes, design rules, QR matrix and the PDF writer (ADR-0017). */
class QrSupportTest extends TestCase
{
    use BuildsPortal, RefreshDatabase;

    public function test_expired_visitor_sessions_are_deleted_and_scans_are_kept(): void
    {
        $live = $this->livePortal('qr-cleanup');
        $code = $this->tableCode($live);
        $this->withHeaders($this->phone())->get('/q/'.$code->public_token)->assertRedirect();
        $this->assertSame(1, VisitorSession::acrossTenants()->count());

        $this->assertSame(0, (new CleanupExpiredVisitorSessionsJob)->handle(), 'not expired yet');
        $this->travel(91)->days();
        $this->assertSame(1, (new CleanupExpiredVisitorSessionsJob)->handle());
        $this->assertSame(0, VisitorSession::acrossTenants()->count());
        $scan = QrScanEvent::acrossTenants()->sole();
        $this->assertNull($scan->visitor_id, 'the scan stays, anonymous');

        $this->artisan('schedule:list')->expectsOutputToContain('qr:cleanup-visitor-sessions')->assertSuccessful();
    }

    public function test_device_classes(): void
    {
        $cases = [
            'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148' => DeviceType::Mobile,
            'Mozilla/5.0 (Linux; Android 14; Pixel 8) Chrome/120 Mobile Safari/537.36' => DeviceType::Mobile,
            'Mozilla/5.0 (Linux; Android 13; SM-X200) Chrome/120 Safari/537.36' => DeviceType::Tablet,
            'Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X)' => DeviceType::Tablet,
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120' => DeviceType::Desktop,
            'Googlebot/2.1 (+http://www.google.com/bot.html)' => DeviceType::Bot,
            'WhatsApp/2.23' => DeviceType::Bot,
            '' => DeviceType::Bot,
        ];
        foreach ($cases as $ua => $expected) {
            $this->assertSame($expected, DeviceType::fromUserAgent($ua), $ua);
        }
        $this->assertSame(DeviceType::Bot, DeviceType::fromUserAgent(null));
    }

    public function test_design_rules(): void
    {
        $design = QrDesign::fromInput(['foreground' => '#1A3D2E', 'logo' => '0', 'label' => "  Karibu \n sana ", 'caption' => 'false']);
        $this->assertSame(['#1a3d2e', false, 'Karibu sana', false], [$design->foreground, $design->logo, $design->label, $design->caption]);
        $this->assertSame('#000000', QrDesign::fromStored(null)->foreground);
        $this->assertSame('#000000', QrDesign::fromStored(['foreground' => '#ffff00'])->foreground, 'bad stored values fall back');

        foreach ([['foreground' => '#777777'], ['foreground' => 'url(x)'], ['label' => str_repeat('é', 41)]] as $bad) {
            try {
                QrDesign::fromInput($bad);
                $this->fail(json_encode($bad));
            } catch (QrRuleViolation) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_matrix_has_logo_space_only_with_high_error_correction(): void
    {
        $encoder = app(QrMatrixEncoder::class);
        $plain = $encoder->encode('https://example.test/q/AbCdEfGhIjKlMnOpQrSt', false);
        $logo = $encoder->encode('https://example.test/q/AbCdEfGhIjKlMnOpQrSt', true);
        $this->assertNull($plain['logo']);
        $this->assertNotNull($logo['logo']);
        $this->assertLessThanOrEqual(QrMatrixEncoder::LOGO_RATIO, $logo['logo']['width'] / $logo['size']);
        $this->assertCount($plain['size'], $plain['modules']);
        // Finder pattern corner is dark.
        $this->assertTrue((bool) $plain['modules'][0][0]);
    }

    public function test_pdf_writer_produces_a_valid_structure(): void
    {
        $pdf = (new PdfDocument)->setTitle('Test (1)')->addPage()
            ->rect(10, 10, 20, 20, [0, 0, 0])
            ->centeredText('Karibu — chakula (bei) \\ ok', 100, 100, 12, true, 200)
            ->output();

        $this->assertStringStartsWith('%PDF-1.', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);
        preg_match('/startxref\s+(\d+)/', $pdf, $m);
        $this->assertSame('xref', substr($pdf, (int) $m[1], 4), 'startxref points at the table');
        preg_match_all('/^(\d{10}) 00000 n /m', $pdf, $offsets);
        foreach ($offsets[1] as $i => $offset) {
            $this->assertMatchesRegularExpression('/^'.($i + 1).' 0 obj/', substr($pdf, (int) $offset, 12));
        }
        $this->assertStringContainsString('/Title (Test \\(1\\))', $pdf);
        $this->assertSame(PdfDocument::winAnsi('—'), "\x97");
        $this->assertGreaterThan(PdfDocument::textWidth('ii', 12, false), PdfDocument::textWidth('MM', 12, false));
    }
}
