<?php

namespace App\Services\Feedback;

use App\Enums\Feedback\FeedbackStatus;
use App\Exceptions\Feedback\FeedbackRejected;
use App\Jobs\Notification\SendOperationalNotificationJob;
use App\Models\Customer\Customer;
use App\Models\Feedback\CustomerFeedback;
use App\Models\Feedback\FeedbackResponse;
use App\Models\Qr\QrCode;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Models\Tenancy\TenantMembership;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Services\Audit\AuditService;
use App\Support\Notification\NotificationEvents;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Customer feedback (SRS §09, ADR-0021 §9–11, §19, §21).
 *
 * - Anyone may leave feedback, on every plan: a rating 1–5, an optional comment (≤1000
 *   characters) and optionally the branch. One per visitor or customer, branch and local day
 *   (dedupe_key); the route also limits submissions per IP address.
 * - No review gating and no rewards: the thank-you page shows the review links whatever the
 *   rating, and nothing about the feedback changes what a customer can claim or earn.
 * - Feedback is private to the restaurant. Branch-limited staff only see their branches'
 *   feedback (feedback without a branch is for all-branch staff).
 * - Replies need feedback.respond and are audited. A signed-in customer sees replies on their
 *   account page; they are e-mailed only when the customer ticked "e-mail me a reply" and
 *   their address is verified, queued after commit.
 */
class FeedbackService
{
    public const MAX_COMMENT = 1000;

    public const MAX_RESPONSE = 2000;

    public const SETTING_NOTIFY = 'notifications.feedback_received';

    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantAccessService $access,
        private readonly AuditService $audit,
    ) {}

    public function submit(Tenant $tenant, ?Branch $branch, ?Customer $customer, ?int $visitorId, ?QrCode $qr, mixed $rating, mixed $comment, bool $wantsReply, string $locale): CustomerFeedback
    {
        return $this->context->run($tenant, function () use ($tenant, $branch, $customer, $visitorId, $qr, $rating, $comment, $wantsReply, $locale): CustomerFeedback {
            $rating = filter_var($rating, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
            if ($rating === false) {
                throw new FeedbackRejected('rating', __('Choose a rating from 1 to 5 stars.'));
            }
            $comment = self::cleanText($comment);
            if ($comment !== null && mb_strlen($comment) > self::MAX_COMMENT) {
                throw new FeedbackRejected('comment', __('Keep your comment under :max characters.', ['max' => self::MAX_COMMENT]));
            }
            if ($branch !== null && $branch->tenant_id !== $tenant->id) {
                throw new FeedbackRejected('branch', __('Choose a branch of this restaurant.'));
            }
            if ($customer !== null && ($customer->tenant_id !== $tenant->id || ! $customer->isActive())) {
                $customer = null;
            }
            // A reply by e-mail only to a signed-in customer with a verified address.
            $wantsReply = $wantsReply && $customer !== null && $customer->email_verified_at !== null && $customer->email() !== null;

            $day = now()->setTimezone($tenant->timezone)->format('Y-m-d');
            $who = $customer !== null ? 'c:'.$customer->id : ($visitorId !== null ? 'v:'.$visitorId : null);
            $dedupe = $who === null ? null : hash_hmac('sha256', 'feedback|'.$tenant->id.'|'.($branch?->id ?? 0).'|'.$day.'|'.$who, (string) config('app.key'));

            try {
                $feedback = DB::transaction(function () use ($branch, $customer, $visitorId, $qr, $rating, $comment, $wantsReply, $locale, $dedupe): CustomerFeedback {
                    $feedback = new CustomerFeedback;
                    $feedback->forceFill([
                        'branch_id' => $branch?->id,
                        'customer_id' => $customer?->id,
                        'visitor_id' => $visitorId,
                        'qr_code_id' => $qr?->id,
                        'rating' => $rating,
                        'comment' => $comment,
                        'wants_reply' => $wantsReply,
                        'locale' => in_array($locale, ['en', 'sw'], true) ? $locale : 'en',
                        'status' => FeedbackStatus::New,
                        'dedupe_key' => $dedupe,
                        'submitted_at' => now(),
                    ])->save();
                    $this->queueStaffNotifications($feedback);

                    return $feedback;
                });
            } catch (UniqueConstraintViolationException) {
                throw new FeedbackRejected('duplicate', __('You already left feedback today. Thank you!'));
            }

            return $feedback;
        });
    }

    /**
     * Feedback the member may see: their branches only when branch-limited.
     *
     * @return Builder<CustomerFeedback>
     */
    public function visibleTo(User $user, Tenant $tenant): Builder
    {
        $query = CustomerFeedback::query();
        $membership = $this->access->membershipFor($user, $tenant);
        $branchIds = $membership === null ? [] : $this->access->branchIds($membership);

        return $branchIds === null ? $query : $query->whereIn('branch_id', $branchIds ?: [0]);
    }

    public function canSee(User $user, Tenant $tenant, CustomerFeedback $feedback): bool
    {
        if (! $this->access->can($user, 'feedback.view', $tenant)) {
            return false;
        }

        return $this->visibleTo($user, $tenant)->whereKey($feedback->id)->exists();
    }

    /** Opening new feedback marks it read. */
    public function markRead(CustomerFeedback $feedback): void
    {
        if ($feedback->status === FeedbackStatus::New) {
            CustomerFeedback::query()->whereKey($feedback->id)->where('status', FeedbackStatus::New->value)
                ->update(['status' => FeedbackStatus::Read->value, 'read_at' => now(), 'updated_at' => now()]);
            $feedback->refresh();
        }
    }

    public function respond(Tenant $tenant, CustomerFeedback $feedback, User $actor, mixed $text): FeedbackResponse
    {
        $this->authorize($tenant, $feedback, $actor, 'feedback.respond');
        $text = self::cleanText($text);
        if ($text === null) {
            throw new FeedbackRejected('response', __('Write a reply.'));
        }
        if (mb_strlen($text) > self::MAX_RESPONSE) {
            throw new FeedbackRejected('response', __('Keep your reply under :max characters.', ['max' => self::MAX_RESPONSE]));
        }

        return DB::transaction(function () use ($tenant, $feedback, $actor, $text): FeedbackResponse {
            $locked = CustomerFeedback::query()->whereKey($feedback->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === FeedbackStatus::Hidden) {
                throw new FeedbackRejected('hidden', __('Restore this feedback before replying.'));
            }
            $response = new FeedbackResponse;
            $response->forceFill(['feedback_id' => $locked->id, 'user_id' => $actor->id, 'response' => $text])->save();
            $locked->forceFill([
                'status' => $locked->status === FeedbackStatus::Archived ? FeedbackStatus::Archived : FeedbackStatus::Responded,
                'read_at' => $locked->read_at ?? now(),
                'responded_at' => now(),
            ])->save();

            $emailed = false;
            if ($locked->wants_reply && $locked->customer_id !== null && $locked->comment_erased_at === null) {
                SendOperationalNotificationJob::dispatch(NotificationEvents::FEEDBACK_REPLY, $tenant->id, 'customer', (int) $locked->customer_id,
                    ['restaurant' => $tenant->name, 'reply' => $text, 'locale' => $locked->locale],
                    route('customer.account', ['restaurant' => $tenant->slug]), 'Open your account');
                $response->forceFill(['notified_at' => now()])->save();
                $emailed = true;
            }
            $this->audit->record('feedback.responded', $locked, ['response' => $response->public_id, 'emailed' => $emailed], actor: $actor);

            return $response;
        });
    }

    public function hide(Tenant $tenant, CustomerFeedback $feedback, User $actor, mixed $reason): void
    {
        $this->authorize($tenant, $feedback, $actor, 'feedback.respond');
        $reason = self::cleanText($reason);
        DB::transaction(function () use ($feedback, $actor, $reason): void {
            $locked = CustomerFeedback::query()->whereKey($feedback->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === FeedbackStatus::Hidden) {
                return;
            }
            $locked->forceFill(['status' => FeedbackStatus::Hidden, 'hidden_at' => now(), 'hidden_by' => $actor->id,
                'hidden_reason' => $reason !== null ? mb_substr($reason, 0, 255) : null])->save();
            $this->audit->record('feedback.hidden', $locked, ['reason' => $locked->hidden_reason], actor: $actor);
        });
    }

    public function restore(Tenant $tenant, CustomerFeedback $feedback, User $actor): void
    {
        $this->authorize($tenant, $feedback, $actor, 'feedback.respond');
        DB::transaction(function () use ($feedback, $actor): void {
            $locked = CustomerFeedback::query()->whereKey($feedback->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, [FeedbackStatus::Hidden, FeedbackStatus::Archived], true)) {
                return;
            }
            $from = $locked->status;
            $locked->forceFill([
                'status' => $locked->responded_at !== null ? FeedbackStatus::Responded : FeedbackStatus::Read,
                'hidden_at' => null, 'hidden_by' => null, 'hidden_reason' => null,
                'read_at' => $locked->read_at ?? now(),
            ])->save();
            $this->audit->record('feedback.restored', $locked, ['from' => $from->value], actor: $actor);
        });
    }

    public function archive(Tenant $tenant, CustomerFeedback $feedback, User $actor): void
    {
        $this->authorize($tenant, $feedback, $actor, 'feedback.respond');
        DB::transaction(function () use ($feedback, $actor): void {
            $locked = CustomerFeedback::query()->whereKey($feedback->id)->lockForUpdate()->firstOrFail();
            if (in_array($locked->status, [FeedbackStatus::Archived, FeedbackStatus::Hidden], true)) {
                return;
            }
            $locked->forceFill(['status' => FeedbackStatus::Archived, 'read_at' => $locked->read_at ?? now()])->save();
            $this->audit->record('feedback.archived', $locked, [], actor: $actor);
        });
    }

    /**
     * Retention (ADR-0021 §21): feedback older than the retention period loses its comment,
     * replies and every link to a person; the anonymous rating stays so past reports do not
     * change. Runs inside the tenant context.
     */
    public function applyRetention(): int
    {
        $this->context->tenantOrFail('feedback retention');
        $cutoff = now()->subMonths((int) config('operations.feedback_retention_months', 24));
        $done = 0;
        CustomerFeedback::query()->where('submitted_at', '<', $cutoff)
            ->where(fn ($q) => $q->whereNotNull('comment')->orWhereNotNull('customer_id')->orWhereNotNull('visitor_id')->orWhereNotNull('dedupe_key')
                ->orWhereExists(fn ($e) => $e->from('feedback_responses')->whereColumn('feedback_responses.feedback_id', 'customer_feedback.id')))
            ->orderBy('id')->chunkById(200, function ($rows) use (&$done): void {
                DB::transaction(function () use ($rows, &$done): void {
                    $ids = $rows->pluck('id')->all();
                    FeedbackResponse::query()->whereIn('feedback_id', $ids)->delete();
                    CustomerFeedback::query()->whereIn('id', $ids)->update([
                        'comment' => null, 'comment_erased_at' => DB::raw('COALESCE(comment_erased_at, CURRENT_TIMESTAMP)'),
                        'customer_id' => null, 'visitor_id' => null, 'dedupe_key' => null, 'wants_reply' => false,
                        'hidden_reason' => null, 'updated_at' => now(),
                    ]);
                    $done += count($ids);
                });
            });

        return $done;
    }

    private function authorize(Tenant $tenant, CustomerFeedback $feedback, User $actor, string $permission): void
    {
        if ($feedback->tenant_id !== $tenant->id || ! $this->access->can($actor, $permission, $tenant) || ! $this->canSee($actor, $tenant, $feedback)) {
            throw new FeedbackRejected('forbidden', __('You are not allowed to do this.'));
        }
    }

    /** E-mail the staff who can reply (unless the restaurant switched it off), after commit. */
    private function queueStaffNotifications(CustomerFeedback $feedback): void
    {
        $tenant = $this->context->tenantOrFail('feedback notification');
        $enabled = DB::table('tenant_settings')->where('tenant_id', $tenant->id)->where('setting_key', self::SETTING_NOTIFY)->value('setting_value');
        if ($enabled !== null && in_array(trim((string) $enabled, '"'), ['0', 'false', ''], true)) {
            return;
        }
        $branch = $feedback->branch_id !== null ? Branch::query()->find($feedback->branch_id) : null;
        $memberships = TenantMembership::query()->where('tenant_id', $tenant->id)->where('status', 'active')->with('user')->orderBy('id')->limit(200)->get();
        $sent = 0;
        foreach ($memberships as $membership) {
            $user = $membership->user;
            if ($user === null || ! $this->access->can($user, 'feedback.respond', $tenant, $branch)) {
                continue;
            }
            if ($branch === null && $this->access->branchIds($membership) !== null) {
                continue; // restaurant-wide feedback goes to all-branch staff only
            }
            SendOperationalNotificationJob::dispatch(NotificationEvents::FEEDBACK_RECEIVED, $tenant->id, 'user', $user->id,
                ['restaurant' => $tenant->name, 'branch' => $branch?->name ?? __('Whole restaurant'), 'rating' => $feedback->rating],
                route('tenant.feedback.show', ['tenant' => $tenant->slug, 'feedback' => $feedback->public_id]), 'Open feedback');
            if (++$sent >= 20) {
                break;
            }
        }
    }

    public static function cleanText(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', str_replace("\r\n", "\n", $value)));

        return $value === '' ? null : $value;
    }
}
