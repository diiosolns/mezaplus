<?php

namespace App\Jobs\Customer;

use App\Models\Customer\CustomerSession;
use App\Models\Customer\CustomerVerificationChallenge;
use App\Models\Notification\NotificationLog;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;

/**
 * SRS §13 hourly CleanupExpiredVerificationCodesJob (ADR-0019 §8): deletes verification
 * challenges `verification.keep_hours` after they expire (with their encrypted address), ended
 * customer sessions a day after they ended, and notification logs older than
 * `retention.notification_log_days`. Spans restaurants deliberately: it only deletes expired
 * rows, in batches.
 */
class CleanupExpiredVerificationCodesJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    /** @return array{challenges: int, sessions: int, notification_logs: int} */
    public function handle(): array
    {
        $now = now();
        $challengeCutoff = $now->copy()->subHours((int) config('customers.verification.keep_hours', 24));
        $sessionCutoff = $now->copy()->subDay();
        $logCutoff = $now->copy()->subDays((int) config('customers.retention.notification_log_days', 90));

        return [
            'challenges' => self::batches(fn () => CustomerVerificationChallenge::acrossTenants()->where('expires_at', '<', $challengeCutoff)),
            'sessions' => self::batches(fn () => CustomerSession::acrossTenants()
                ->where(fn ($q) => $q->where('expires_at', '<', $sessionCutoff)->orWhere('revoked_at', '<', $sessionCutoff))),
            'notification_logs' => self::batches(fn () => NotificationLog::query()->where('created_at', '<', $logCutoff)),
        ];
    }

    /**
     * @template TModel of Model
     *
     * @param  callable(): Builder<TModel>  $query
     */
    private static function batches(callable $query): int
    {
        $deleted = 0;
        do {
            $ids = $query()->orderBy('id')->limit(500)->pluck('id');
            if ($ids->isNotEmpty()) {
                $deleted += $query()->whereIn('id', $ids)->delete();
            }
        } while ($ids->count() === 500);

        return $deleted;
    }
}
