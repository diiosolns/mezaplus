<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Receives Content-Security-Policy violation reports (ADR-0022 §4) and logs a short, redacted
 * summary: the directive, the blocked source and the page path (never query strings).
 */
class CspReportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $body = json_decode((string) $request->getContent(), true);
        $report = is_array($body) ? ($body['csp-report'] ?? $body[0]['body'] ?? $body) : [];
        if (is_array($report)) {
            $path = static fn ($url): string => Str::limit((string) (parse_url((string) $url, PHP_URL_PATH) ?? ''), 120, '');
            Log::warning('csp.violation', [
                'directive' => Str::limit((string) ($report['violated-directive'] ?? $report['effectiveDirective'] ?? ''), 60, ''),
                'blocked' => Str::limit((string) ($report['blocked-uri'] ?? $report['blockedURL'] ?? ''), 80, ''),
                'page' => $path($report['document-uri'] ?? $report['documentURL'] ?? ''),
                'mode' => (string) ($report['disposition'] ?? ''),
            ]);
        }

        return response()->noContent();
    }
}
