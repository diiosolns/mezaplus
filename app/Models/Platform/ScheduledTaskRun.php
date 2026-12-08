<?php

namespace App\Models\Platform;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Last run of a scheduled task (ADR-0021 §18), written by the scheduler hooks in
 * routes/console.php and read by the platform health screen.
 *
 * @property int $id
 * @property string $task
 * @property int $expected_every_minutes
 * @property Carbon|null $last_started_at
 * @property Carbon|null $last_finished_at
 * @property string|null $last_status
 * @property int|null $last_duration_ms
 * @property string|null $last_error
 * @property Carbon|null $last_success_at
 */
class ScheduledTaskRun extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'expected_every_minutes' => 'integer',
            'last_started_at' => 'datetime',
            'last_finished_at' => 'datetime',
            'last_duration_ms' => 'integer',
            'last_success_at' => 'datetime',
        ];
    }

    /** Overdue when it has not succeeded within twice its interval plus 10 minutes of grace. */
    public function overdue(?Carbon $now = null): bool
    {
        $now ??= now();
        $limit = $this->expected_every_minutes * 2 + 10;

        return $this->last_success_at === null || $this->last_success_at->lt($now->copy()->subMinutes($limit));
    }
}
