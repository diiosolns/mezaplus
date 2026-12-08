<?php

namespace App\Services\Platform;

use App\Exceptions\Platform\PlatformOperationRejected;
use App\Models\User;
use App\Services\Audit\AuditService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Queue health for the platform (ADR-0021 §18): jobs waiting in the database queue, the
 * oldest wait, and failed jobs. Retrying or deleting a failed job needs platform.jobs.manage
 * and is audited. The payload of a failed job is never shown (it can hold personal data);
 * only the job class, queue, time and the first line of the error.
 */
class JobHealthService
{
    public function __construct(private readonly AuditService $audit) {}

    /** @return array{waiting: int, oldest_minutes: int|null, warning: bool, driver: string} */
    public function backlog(): array
    {
        $driver = (string) config('queue.default');
        if (! Schema::hasTable('jobs')) {
            return ['waiting' => 0, 'oldest_minutes' => null, 'warning' => false, 'driver' => $driver];
        }
        $now = now()->getTimestamp();
        $waiting = (int) DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<=', $now)->count();
        $oldest = DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<=', $now)->min('available_at');
        $minutes = $oldest === null ? null : intdiv($now - (int) $oldest, 60);

        return ['waiting' => $waiting, 'oldest_minutes' => $minutes,
            'warning' => $minutes !== null && $minutes >= (int) config('operations.queue_backlog_warning_minutes', 15), 'driver' => $driver];
    }

    /** @return list<array{uuid: string, job: string, queue: string, failed_at: string, error: string}> */
    public function failed(int $limit = 50): array
    {
        return DB::table('failed_jobs')->orderByDesc('id')->limit($limit)->get(['uuid', 'queue', 'payload', 'exception', 'failed_at'])
            ->map(fn ($row): array => [
                'uuid' => (string) $row->uuid,
                'job' => self::jobName((string) $row->payload),
                'queue' => (string) $row->queue,
                'failed_at' => (string) $row->failed_at,
                'error' => Str::limit(strtok((string) $row->exception, "\n") ?: '', 200),
            ])->all();
    }

    public function failedCount(): int
    {
        return (int) DB::table('failed_jobs')->count();
    }

    public function retry(string $uuid, User $actor): void
    {
        $job = $this->find($uuid);
        Artisan::call('queue:retry', ['id' => [$uuid]]);
        $this->audit->record('platform.job_retried', null, ['uuid' => $uuid, 'job' => $job], tenantId: null, actor: $actor);
    }

    public function forget(string $uuid, User $actor): void
    {
        $job = $this->find($uuid);
        Artisan::call('queue:forget', ['id' => $uuid]);
        $this->audit->record('platform.job_deleted', null, ['uuid' => $uuid, 'job' => $job], tenantId: null, actor: $actor);
    }

    private function find(string $uuid): string
    {
        if (preg_match('/^[0-9a-f-]{36}$/', $uuid) !== 1) {
            throw new PlatformOperationRejected('not_found', __('This failed job no longer exists.'));
        }
        $payload = DB::table('failed_jobs')->where('uuid', $uuid)->value('payload');
        if ($payload === null) {
            throw new PlatformOperationRejected('not_found', __('This failed job no longer exists.'));
        }

        return self::jobName((string) $payload);
    }

    private static function jobName(string $payload): string
    {
        $data = json_decode($payload, true);
        $name = is_array($data) ? (string) ($data['displayName'] ?? '') : '';

        return $name === '' ? __('Unknown job') : class_basename($name);
    }
}
