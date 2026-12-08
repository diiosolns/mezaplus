<?php

namespace App\Services\Audit;

use App\Models\Audit\ActivityLog;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;

/**
 * SRS §10 AuditService: append-only record of sensitive activity (activity_logs).
 *
 * Callers pass only the metadata they mean to keep; keys that look like secrets are
 * stripped defensively. Writes join the caller's transaction, so an audit row exists
 * exactly when the audited change committed.
 */
class AuditService
{
    private const SECRET_KEYS = ['password', 'password_confirmation', 'current_password', 'token', 'secret', 'remember_token'];

    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $action,
        ?Model $subject = null,
        array $metadata = [],
        ?int $tenantId = null,
        ?User $actor = null,
        string $actorType = 'user',
        ?int $actorId = null,
    ): ActivityLog {
        $actor ??= Auth::user() instanceof User ? Auth::user() : null;

        $log = new ActivityLog;
        $log->forceFill([
            'tenant_id' => $tenantId ?? $this->context->id(),
            // A non-user actor (a verified customer, ADR-0019) is named by type and id.
            'actor_type' => $actor !== null || $actorId !== null ? $actorType : 'system',
            'actor_id' => $actor?->id ?? $actorId,
            'action' => $action,
            'subject_type' => $subject !== null ? self::subjectType($subject) : null,
            'subject_id' => $subject?->getKey(),
            'metadata' => self::clean($metadata) ?: null,
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
            'request_id' => Context::get('request_id'),
            'occurred_at' => now(),
        ]);
        $log->save();

        return $log;
    }

    /** Short, stable subject names (not FQCNs) so renaming a class does not orphan logs. */
    public static function subjectType(Model $subject): string
    {
        return $subject->getTable();
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private static function clean(array $metadata): array
    {
        foreach ($metadata as $key => $value) {
            if (in_array(strtolower((string) $key), self::SECRET_KEYS, true)) {
                unset($metadata[$key]);
            } elseif (is_array($value)) {
                $metadata[$key] = self::clean($value);
            }
        }

        return $metadata;
    }
}
