<?php

namespace App\Jobs\Qr;

use App\Models\Qr\VisitorSession;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * SRS §13 daily CleanupExpiredVisitorSessionsJob (ADR-0017 §11): deletes visitor sessions
 * past expires_at in batches; their scans and events stay, with visitor_id set to null.
 */
class CleanupExpiredVisitorSessionsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public function handle(): int
    {
        $deleted = 0;
        do {
            $ids = VisitorSession::acrossTenants()->where('expires_at', '<', now())->orderBy('id')->limit(500)->pluck('id');
            if ($ids->isNotEmpty()) {
                $deleted += VisitorSession::acrossTenants()->whereIn('id', $ids)->delete();
            }
        } while ($ids->count() === 500);

        return $deleted;
    }
}
