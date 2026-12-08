<?php

namespace App\Services\Platform;

use App\Enums\Platform\AnnouncementAudience;
use App\Enums\Platform\AnnouncementStatus;
use App\Exceptions\Platform\PlatformOperationRejected;
use App\Models\Platform\PlatformAnnouncement;
use App\Models\Tenancy\Tenant;
use App\Models\Tenancy\TenantMembership;
use App\Models\User;
use App\Services\Audit\AuditService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Platform announcements (ADR-0021 §15): plain text for all restaurants, owners only, or
 * restaurants on chosen plans, between a start and an optional end. Shown as a banner in the
 * restaurant workspace; each user can dismiss one. Changes need
 * platform.announcements.manage and are audited.
 */
class AnnouncementService
{
    public function __construct(private readonly AuditService $audit) {}

    /** @param array{title?: mixed, content?: mixed, audience?: mixed, plans?: mixed, starts_at?: mixed, ends_at?: mixed} $data */
    public function save(?PlatformAnnouncement $announcement, array $data, User $actor): PlatformAnnouncement
    {
        $title = self::text($data['title'] ?? null, 120, 'title', __('Enter a title.'));
        $content = self::text($data['content'] ?? null, 2000, 'content', __('Write the announcement.'));
        $audience = AnnouncementAudience::tryFrom((string) ($data['audience'] ?? '')) ?? throw new PlatformOperationRejected('audience', __('Choose who sees it.'));
        $plans = null;
        if ($audience === AnnouncementAudience::Plans) {
            $known = DB::table('subscription_plans')->pluck('code')->all();
            $plans = array_values(array_unique(array_filter((array) ($data['plans'] ?? []), fn ($c): bool => is_string($c) && in_array($c, $known, true))));
            if ($plans === []) {
                throw new PlatformOperationRejected('plans', __('Choose at least one plan.'));
            }
        }
        $tz = (string) config('mezaplus.display_timezone', 'Africa/Dar_es_Salaam');
        $starts = self::time($data['starts_at'] ?? null, $tz) ?? CarbonImmutable::now();
        $ends = self::time($data['ends_at'] ?? null, $tz);
        if ($ends !== null && $ends->lte($starts)) {
            throw new PlatformOperationRejected('ends_at', __('The end must be after the start.'));
        }
        if ($announcement !== null && $announcement->status === AnnouncementStatus::Archived) {
            throw new PlatformOperationRejected('status', __('Archived announcements cannot be changed.'));
        }

        return DB::transaction(function () use ($announcement, $title, $content, $audience, $plans, $starts, $ends, $actor): PlatformAnnouncement {
            $model = $announcement ?? new PlatformAnnouncement;
            $model->forceFill([
                'title' => $title, 'content' => $content, 'audience' => $audience, 'plan_codes' => $plans,
                'starts_at' => $starts, 'ends_at' => $ends,
            ]);
            if ($announcement === null) {
                $model->forceFill(['status' => AnnouncementStatus::Draft, 'created_by' => $actor->id]);
            }
            $model->save();
            $this->audit->record($announcement === null ? 'announcement.created' : 'announcement.updated', $model,
                ['title' => $title, 'audience' => $audience->value, 'plans' => $plans], tenantId: null, actor: $actor);

            return $model;
        });
    }

    public function publish(PlatformAnnouncement $announcement, User $actor): void
    {
        if ($announcement->status !== AnnouncementStatus::Draft) {
            throw new PlatformOperationRejected('status', __('Only drafts can be published.'));
        }
        DB::transaction(function () use ($announcement, $actor): void {
            $announcement->forceFill(['status' => AnnouncementStatus::Published, 'published_at' => now()])->save();
            $this->audit->record('announcement.published', $announcement, ['title' => $announcement->title], tenantId: null, actor: $actor);
        });
    }

    public function archive(PlatformAnnouncement $announcement, User $actor): void
    {
        if ($announcement->status === AnnouncementStatus::Archived) {
            return;
        }
        DB::transaction(function () use ($announcement, $actor): void {
            $announcement->forceFill(['status' => AnnouncementStatus::Archived, 'published_at' => $announcement->published_at ?? now()])->save();
            $this->audit->record('announcement.archived', $announcement, ['title' => $announcement->title], tenantId: null, actor: $actor);
        });
    }

    /**
     * Live announcements for this user in this restaurant's workspace, not dismissed.
     *
     * @return Collection<int, PlatformAnnouncement>
     */
    public function forWorkspace(User $user, Tenant $tenant, ?TenantMembership $membership): Collection
    {
        $now = now();
        $live = PlatformAnnouncement::query()->where('status', AnnouncementStatus::Published->value)
            ->where('starts_at', '<=', $now)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->whereNotExists(fn ($q) => $q->from('platform_announcement_dismissals')->whereColumn('announcement_id', 'platform_announcements.id')->where('user_id', $user->id))
            ->orderByDesc('starts_at')->limit(10)->get();
        if ($live->isEmpty()) {
            return $live;
        }
        $plan = DB::table('tenant_subscriptions')->join('subscription_plans', 'subscription_plans.id', '=', 'tenant_subscriptions.plan_id')
            ->where('tenant_subscriptions.tenant_id', $tenant->id)->orderByDesc('tenant_subscriptions.id')->value('subscription_plans.code');

        return $live->filter(fn (PlatformAnnouncement $a): bool => match ($a->audience) {
            AnnouncementAudience::All => true,
            AnnouncementAudience::Owners => (bool) $membership?->is_owner,
            AnnouncementAudience::Plans => $plan !== null && in_array($plan, $a->plan_codes ?? [], true),
        })->values();
    }

    public function dismiss(PlatformAnnouncement $announcement, User $user): void
    {
        DB::table('platform_announcement_dismissals')->insertOrIgnore([
            'announcement_id' => $announcement->id, 'user_id' => $user->id, 'dismissed_at' => now(),
        ]);
    }

    private static function text(mixed $value, int $max, string $field, string $empty): string
    {
        $value = is_string($value) ? trim(str_replace("\r\n", "\n", $value)) : '';
        $value = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
        if ($value === '') {
            throw new PlatformOperationRejected($field, $empty);
        }
        if (mb_strlen($value) > $max) {
            throw new PlatformOperationRejected($field, __('Keep it under :max characters.', ['max' => $max]));
        }

        return $value;
    }

    private static function time(mixed $value, string $tz): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse($value, $tz)->utc();
        } catch (\Throwable) {
            throw new PlatformOperationRejected('date', __('Enter a valid date and time.'));
        }
    }
}
