<?php

namespace App\Services\Platform;

use App\Models\Platform\ScheduledTaskRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Heartbeat of the scheduled tasks (ADR-0021 §18), listed in config/operations.php.
 *
 * - dispatched(): the scheduler queued the task (routes/console.php `before` hook).
 * - finished()/failed(): the queue worker ran it (queue events, AppServiceProvider).
 * A task is overdue when it has not succeeded within twice its interval plus 10 minutes.
 * Monitoring never breaks the task: database errors here are swallowed and reported.
 */
class ScheduledTaskMonitor
{
    /** @var array<string, float> job class => start time */
    private array $started = [];

    /** @return array<string, array{every: int, job: class-string}> */
    public function tasks(): array
    {
        return config('operations.scheduled_tasks', []);
    }

    public function taskForJob(string $class): ?string
    {
        foreach ($this->tasks() as $task => $def) {
            if ($def['job'] === $class) {
                return $task;
            }
        }

        return null;
    }

    public function dispatched(string $task): void
    {
        $this->write($task, ['last_started_at' => now()]);
    }

    public function jobStarting(string $class): void
    {
        if ($this->taskForJob($class) !== null) {
            $this->started[$class] = microtime(true);
        }
    }

    public function jobFinished(string $class): void
    {
        $task = $this->taskForJob($class);
        if ($task === null) {
            return;
        }
        $this->write($task, [
            'last_finished_at' => now(),
            'last_status' => 'success',
            'last_success_at' => now(),
            'last_error' => null,
            'last_duration_ms' => $this->duration($class),
        ]);
    }

    public function jobFailed(string $class, Throwable $e): void
    {
        $task = $this->taskForJob($class);
        if ($task === null) {
            return;
        }
        $this->write($task, [
            'last_finished_at' => now(),
            'last_status' => 'failed',
            'last_error' => Str::limit(class_basename($e).': '.$e->getMessage(), 250, ''),
            'last_duration_ms' => $this->duration($class),
        ]);
    }

    /**
     * Every configured task with its last run (tasks that never ran are included).
     *
     * @return list<array{task: string, every: int, run: ScheduledTaskRun|null, overdue: bool}>
     */
    public function status(): array
    {
        $runs = ScheduledTaskRun::query()->get()->keyBy('task');
        $out = [];
        foreach ($this->tasks() as $task => $def) {
            $run = $runs[$task] ?? null;
            $out[] = ['task' => $task, 'every' => (int) $def['every'], 'run' => $run,
                'overdue' => $run === null ? true : $run->overdue()];
        }

        return $out;
    }

    private function duration(string $class): ?int
    {
        $start = $this->started[$class] ?? null;
        unset($this->started[$class]);

        return $start === null ? null : (int) min(4294967295, round((microtime(true) - $start) * 1000));
    }

    /** @param array<string, mixed> $values */
    private function write(string $task, array $values): void
    {
        try {
            $every = (int) ($this->tasks()[$task]['every'] ?? 60);
            DB::table('scheduled_task_runs')->upsert(
                [array_merge(['task' => $task, 'expected_every_minutes' => $every, 'created_at' => now(), 'updated_at' => now()], $values)],
                ['task'],
                array_merge(array_keys($values), ['expected_every_minutes', 'updated_at']),
            );
        } catch (Throwable $e) {
            report($e);
        }
    }
}
