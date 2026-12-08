<?php

namespace App\Models\Feedback;

use App\Enums\Feedback\ReviewProvider;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Tenancy\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SRS §07.8 review_links (ADR-0021 §11): an https link to an independent review site, for the
 * restaurant (branch_id NULL) or one branch, shown to every feedback submitter.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $public_id
 * @property int|null $branch_id
 * @property ReviewProvider $provider
 * @property string|null $label
 * @property string $url
 * @property string $status
 * @property int $sort_order
 */
class ReviewLink extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $guarded = ['*'];

    protected $attributes = ['status' => 'active', 'sort_order' => 0];

    protected function casts(): array
    {
        return ['provider' => ReviewProvider::class, 'sort_order' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function displayLabel(): string
    {
        return $this->label ?: __('Review us on :site', ['site' => $this->provider->label()]);
    }
}
