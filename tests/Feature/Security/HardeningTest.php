<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\SecurityHeaders;
use App\Providers\AppServiceProvider;
use App\Support\Logging\RedactSensitiveData;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Monolog\Handler\TestHandler;
use Tests\Feature\Qr\BuildsPortal;
use Tests\TestCase;

/**
 * Phase 12 hardening (SRS §12, ADR-0022 §3–5): Content-Security-Policy with nonces, no inline
 * event handlers, log redaction, trusted proxies and the scheduled queue worker settings.
 */
class HardeningTest extends TestCase
{
    use BuildsPortal, RefreshDatabase;

    private function nonceOf(string $policy): string
    {
        $this->assertMatchesRegularExpression("/'nonce-([A-Za-z0-9]+)'/", $policy);
        preg_match("/'nonce-([A-Za-z0-9]+)'/", $policy, $m);

        return $m[1];
    }

    public function test_the_portal_policy_is_enforced_without_eval_and_its_scripts_carry_the_nonce(): void
    {
        $live = $this->livePortal('csp-portal');
        $response = $this->followingRedirects()->get('/r/csp-portal/menu')->assertOk();
        $policy = (string) $response->headers->get('Content-Security-Policy');

        $this->assertStringNotContainsString('unsafe-eval', $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringContainsString("frame-ancestors 'self'", $policy);
        $this->assertStringContainsString("form-action 'self'", $policy);
        $this->assertStringContainsString('report-uri /csp-report', $policy);
        $nonce = $this->nonceOf($policy);
        // Every <script> on the page carries this request's nonce.
        preg_match_all('/<script\b[^>]*>/i', $response->getContent(), $tags);
        foreach ($tags[0] as $tag) {
            $this->assertStringContainsString('nonce="'.$nonce.'"', $tag);
        }
        // A second request gets a different nonce.
        $again = $this->followingRedirects()->get('/r/csp-portal/menu');
        $this->assertNotSame($nonce, $this->nonceOf((string) $again->headers->get('Content-Security-Policy')));
        unset($live);
    }

    public function test_staff_pages_report_or_enforce_as_configured_and_marketing_is_enforced(): void
    {
        $user = $this->registerTenant(['slug' => 'csp-staff'])->owner;

        $marketing = $this->get('/');
        $this->assertStringContainsString("'unsafe-eval'", (string) $marketing->headers->get('Content-Security-Policy'));

        config(['mezaplus.security.csp_staff_mode' => 'report']);
        $report = $this->actingAs($user)->get(route('account.profile'));
        $this->assertNull($report->headers->get('Content-Security-Policy'));
        $this->assertNotNull($report->headers->get('Content-Security-Policy-Report-Only'));

        config(['mezaplus.security.csp_staff_mode' => 'enforce']);
        $enforced = $this->actingAs($user)->get(route('account.profile'));
        $policy = (string) $enforced->headers->get('Content-Security-Policy');
        $nonce = $this->nonceOf($policy);
        preg_match_all('/<script\b[^>]*>/i', $enforced->getContent(), $tags);
        $this->assertNotEmpty($tags[0]);
        foreach ($tags[0] as $tag) {
            $this->assertStringContainsString('nonce="'.$nonce.'"', $tag);
        }
    }

    public function test_a_controller_policy_is_kept_and_the_switch_turns_it_off(): void
    {
        Route::get('/_csp-own', fn () => response('x')->header('Content-Security-Policy', "default-src 'none'; sandbox"))->middleware('web');
        $this->assertSame("default-src 'none'; sandbox", $this->get('/_csp-own')->headers->get('Content-Security-Policy'));

        config(['mezaplus.security.csp' => false]);
        $this->assertNull($this->get('/')->headers->get('Content-Security-Policy'));
    }

    public function test_views_have_no_inline_event_handlers_or_unnonced_scripts(): void
    {
        $offenders = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($it as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $html = (string) file_get_contents($file->getPathname());
            if (preg_match('/\son[a-z]+\s*=\s*["\']/i', $html) === 1 || preg_match('/href\s*=\s*["\']javascript:/i', $html) === 1) {
                $offenders[] = $file->getFilename();
            }
            // Inline <script> must carry the nonce (Livewire @script blocks are run by Livewire).
            $plain = preg_replace('/@script.*?@endscript/s', '', $html);
            if (preg_match('/<script(?![^>]*\b(nonce|src)=)[^>]*>/i', (string) $plain) === 1) {
                $offenders[] = $file->getFilename().' (script without nonce)';
            }
        }
        $this->assertSame([], $offenders);
    }

    public function test_csp_reports_are_accepted_without_a_token_and_logged_briefly(): void
    {
        $handler = new TestHandler;
        Log::getLogger()->pushHandler($handler);
        $this->call('POST', '/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], json_encode(['csp-report' => [
            'document-uri' => 'https://example.test/app/x/menus?secret=abc', 'violated-directive' => 'script-src-elem',
            'blocked-uri' => 'inline', 'disposition' => 'report',
        ]]))->assertNoContent();

        $this->assertTrue($handler->hasWarningThatContains('csp.violation'));
        $record = $handler->getRecords()[0];
        $this->assertSame('/app/x/menus', $record['context']['page']);
        for ($i = 0; $i < 25; $i++) {
            $last = $this->call('POST', '/csp-report', [], [], [], [], '{}');
        }
        $last->assertStatus(429);
    }

    public function test_logs_mask_contacts_tokens_and_secrets(): void
    {
        $text = RedactSensitiveData::text('Customer amina@example.co.tz +255 712 345 678 0754123456 password=hunter2 token: abc Bearer eyJabc.def code=482913 sig 9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08 at 2026-12-08 21:00:00 order 12345');
        foreach (['amina@', '712 345', '0754123456', 'hunter2', 'eyJabc', '482913', '9f86d081'] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
        $this->assertStringContainsString('2026-12-08 21:00:00', $text);
        $this->assertStringContainsString('order 12345', $text);

        $context = RedactSensitiveData::array(['email' => 'x@y.z', 'phone' => '0712', 'nested' => ['otp' => '123'], 'tenant_id' => 5,
            'exception' => new \RuntimeException("SQLSTATE: insert into customers values ('juma@example.com', '+255712000111')")]);
        $this->assertSame('[redacted]', $context['email']);
        $this->assertSame('[redacted]', $context['phone']);
        $this->assertSame('[redacted]', $context['nested']['otp']);
        $this->assertSame(5, $context['tenant_id']);
        $this->assertStringNotContainsString('juma@', $context['exception']);
        $this->assertStringNotContainsString('712000111', $context['exception']);

        // The daily and single channels apply it.
        $this->assertContains(RedactSensitiveData::class, config('logging.channels.daily.tap'));
        $this->assertContains(RedactSensitiveData::class, config('logging.channels.single.tap'));
    }

    public function test_forwarded_headers_count_only_from_trusted_proxies(): void
    {
        Route::get('/_proto', fn (Request $r) => response()->json(['secure' => $r->isSecure(), 'ip' => $r->ip()]))->middleware('web');
        $headers = ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.9'];

        $this->get('/_proto', $headers)->assertJson(['secure' => false, 'ip' => '127.0.0.1']);

        config(['mezaplus.security.trusted_proxies' => '127.0.0.1']);
        (new AppServiceProvider($this->app))->boot();
        $this->get('/_proto', $headers)->assertJson(['secure' => true, 'ip' => '203.0.113.9']);
        TrustProxies::at([]);
    }

    public function test_the_queue_worker_is_scheduled_once_with_retry_after_above_timeout(): void
    {
        $events = collect(app(Schedule::class)->events());
        $worker = $events->first(fn ($e) => str_contains((string) $e->command, 'queue:work'));
        $this->assertNotNull($worker);
        $this->assertTrue($worker->withoutOverlapping);
        $this->assertStringContainsString('--stop-when-empty', $worker->command);
        $this->assertStringContainsString('--max-time=50', $worker->command);
        preg_match('/--timeout=(\d+)/', $worker->command, $m);
        $this->assertGreaterThan((int) $m[1], (int) config('queue.connections.database.retry_after'));
        $this->assertGreaterThan(50, (int) config('queue.connections.database.retry_after'));

        $backup = $events->first(fn ($e) => $e->description === 'backups:daily');
        $this->assertNotNull($backup);
        $this->assertTrue($backup->withoutOverlapping);
        unset($m);
        $this->assertInstanceOf(SecurityHeaders::class, app(SecurityHeaders::class));
    }
}
