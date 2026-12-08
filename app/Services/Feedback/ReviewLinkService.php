<?php

namespace App\Services\Feedback;

use App\Enums\Feedback\ReviewProvider;
use App\Exceptions\Feedback\FeedbackRejected;
use App\Models\Feedback\ReviewLink;
use App\Models\Tenancy\Branch;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Support\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Independent review links (ADR-0021 §11): Google, Tripadvisor, Facebook or another site,
 * https only, for the restaurant or one branch. They are shown to everyone after they leave
 * feedback, whatever the rating: no review gating, no reward for a review. Changes need
 * settings.manage and are audited.
 */
class ReviewLinkService
{
    public const MAX_LINKS = 10;

    public function __construct(private readonly TenantContext $context, private readonly AuditService $audit) {}

    /**
     * Active links for the feedback thank-you page: the branch's own links, then the
     * restaurant-wide ones.
     *
     * @return Collection<int, ReviewLink>
     */
    public function forPortal(?Branch $branch): Collection
    {
        return ReviewLink::query()->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('branch_id')->when($branch !== null, fn ($q) => $q->orWhere('branch_id', $branch->id)))
            ->orderByRaw('branch_id IS NULL')->orderBy('sort_order')->orderBy('id')->get();
    }

    /** @param array{provider?: mixed, label?: mixed, url?: mixed, branch?: mixed, status?: mixed, sort_order?: mixed} $data */
    public function save(?ReviewLink $link, array $data, User $actor): ReviewLink
    {
        $this->context->tenantOrFail('review link');
        $provider = ReviewProvider::tryFrom((string) ($data['provider'] ?? ''));
        if ($provider === null) {
            throw new FeedbackRejected('provider', __('Choose the review site.'));
        }
        $url = self::url($data['url'] ?? null);
        $label = FeedbackService::cleanText($data['label'] ?? null);
        if ($label !== null && mb_strlen($label) > 60) {
            throw new FeedbackRejected('label', __('Keep the label under :max characters.', ['max' => 60]));
        }
        $branch = null;
        if (is_string($data['branch'] ?? null) && $data['branch'] !== '') {
            $branch = Branch::query()->where('public_id', $data['branch'])->first();
            if ($branch === null) {
                throw new FeedbackRejected('branch', __('Choose a branch of this restaurant.'));
            }
        }
        $status = ($data['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
        $sort = max(0, min(999, (int) ($data['sort_order'] ?? 0)));

        return DB::transaction(function () use ($link, $provider, $url, $label, $branch, $status, $sort, $actor): ReviewLink {
            if ($link === null && ReviewLink::query()->lockForUpdate()->count() >= self::MAX_LINKS) {
                throw new FeedbackRejected('limit', __('A restaurant can have at most :max review links.', ['max' => self::MAX_LINKS]));
            }
            $model = $link ?? new ReviewLink;
            $model->forceFill(['provider' => $provider, 'label' => $label, 'url' => $url, 'branch_id' => $branch?->id,
                'status' => $status, 'sort_order' => $sort])->save();
            $this->audit->record($link === null ? 'review_link.created' : 'review_link.updated', $model,
                ['provider' => $provider->value, 'url' => $url, 'branch' => $branch?->public_id, 'status' => $status], actor: $actor);

            return $model;
        });
    }

    public function delete(ReviewLink $link, User $actor): void
    {
        DB::transaction(function () use ($link, $actor): void {
            $this->audit->record('review_link.deleted', $link, ['provider' => $link->provider->value, 'url' => $link->url], actor: $actor);
            $link->delete();
        });
    }

    /** An absolute https URL to a public host, at most 500 characters. */
    public static function url(mixed $value): string
    {
        $url = is_string($value) ? trim($value) : '';
        $parts = $url === '' ? false : parse_url($url);
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
        if ($url === '' || mb_strlen($url) > 500 || ! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || $host === '' || isset($parts['user']) || isset($parts['pass']) || filter_var($url, FILTER_VALIDATE_URL) === false
            || ! str_contains($host, '.') || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP) !== false
            || preg_match('/\s/', $url) === 1) {
            throw new FeedbackRejected('url', __('Enter the full https:// address of your review page.'));
        }

        return $url;
    }
}
