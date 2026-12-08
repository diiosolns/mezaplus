<?php

namespace App\Services\Audit;

use App\Models\Audit\ActivityLog;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Audit log screens (ADR-0021 §17). The platform sees every entry; a restaurant sees only its
 * own (tenant_id is always set by the caller). Filters: action prefix, actor type, period.
 * activity_logs is append-only: these screens only read.
 */
class AuditLogQuery
{
    /**
     * @param  array{action?: mixed, actor?: mixed, from?: mixed, to?: mixed, tenant?: mixed}  $filters
     */
    public function search(?int $tenantId, array $filters, string $timezone, bool $platform = false): LengthAwarePaginator
    {
        $q = ActivityLog::query()->with('actor')->orderByDesc('occurred_at')->orderByDesc('id');
        if (! $platform || $tenantId !== null) {
            $q->where('tenant_id', $tenantId ?? 0);
        }
        $action = is_string($filters['action'] ?? null) ? trim($filters['action']) : '';
        if ($action !== '' && preg_match('/^[a-z0-9_.]{1,60}$/', $action) === 1) {
            $q->where('action', 'like', str_replace(['%', '_'], ['\%', '\_'], $action).'%');
        }
        $actor = $filters['actor'] ?? '';
        if (in_array($actor, ['user', 'customer', 'system'], true)) {
            $q->where('actor_type', $actor);
        }
        foreach (['from' => '>=', 'to' => '<'] as $key => $op) {
            $value = $filters[$key] ?? null;
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
                $day = CarbonImmutable::createFromFormat('!Y-m-d', $value, $timezone);
                if ($day !== false) {
                    $q->where('occurred_at', $op, ($key === 'to' ? $day->addDay() : $day)->utc());
                }
            }
        }

        return $q->paginate(50)->withQueryString();
    }
}
