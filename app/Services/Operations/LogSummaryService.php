<?php

namespace App\Services\Operations;

use App\Support\Logging\RedactSensitiveData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Error monitoring without an external service (ADR-0022 §3): counts ERROR, CRITICAL, ALERT
 * and EMERGENCY entries of the last 24 hours in the application log files and shows the
 * latest few (first line only, redacted again) on Platform → Health.
 */
class LogSummaryService
{
    private const LEVELS = 'ERROR|CRITICAL|ALERT|EMERGENCY';

    /** Read at most this much from the end of each file. */
    private const TAIL_BYTES = 4194304;

    /** @return array{count: int, latest: list<array{at: string, level: string, message: string}>, files: int} */
    public function lastDay(): array
    {
        $since = now()->utc()->subDay();
        $files = array_filter([
            storage_path('logs/laravel.log'),
            storage_path('logs/laravel-'.now()->format('Y-m-d').'.log'),
            storage_path('logs/laravel-'.now()->subDay()->format('Y-m-d').'.log'),
        ], 'is_file');
        $count = 0;
        $latest = [];
        foreach ($files as $file) {
            foreach ($this->entries($file) as [$at, $level, $message]) {
                if ($at->lt($since)) {
                    continue;
                }
                $count++;
                $latest[] = ['at' => $at->toIso8601String(), 'level' => $level,
                    'message' => Str::limit(RedactSensitiveData::text($message), 200)];
            }
        }
        usort($latest, fn ($a, $b) => strcmp($b['at'], $a['at']));

        return ['count' => $count, 'latest' => array_slice($latest, 0, 5), 'files' => count($files)];
    }

    /** @return \Generator<array{0: Carbon, 1: string, 2: string}> */
    private function entries(string $file): \Generator
    {
        $handle = fopen($file, 'rb');
        if ($handle === false) {
            return;
        }
        $size = filesize($file) ?: 0;
        if ($size > self::TAIL_BYTES) {
            fseek($handle, -self::TAIL_BYTES, SEEK_END);
            fgets($handle);
        }
        $pattern = '/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})[^\]]*\] \w+\.('.self::LEVELS.'): (.*)$/';
        while (($line = fgets($handle)) !== false) {
            if (preg_match($pattern, rtrim($line), $m) === 1) {
                yield [Carbon::parse($m[1], config('app.timezone')), $m[2], $m[3]];
            }
        }
        fclose($handle);
    }
}
