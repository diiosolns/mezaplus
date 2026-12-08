<?php

namespace App\Models\Platform;

use App\Enums\Platform\AnnouncementAudience;
use App\Enums\Platform\AnnouncementStatus;
use App\Models\Concerns\HasPublicId;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * SRS §07.1 platform_announcements (ADR-0021 §15): plain text, never HTML.
 *
 * @property int $id
 * @property string $public_id
 * @property string $title
 * @property string $content
 * @property AnnouncementAudience $audience
 * @property list<string>|null $plan_codes
 * @property Carbon $starts_at
 * @property Carbon|null $ends_at
 * @property AnnouncementStatus $status
 * @property int|null $created_by
 * @property Carbon|null $published_at
 */
class PlatformAnnouncement extends Model
{
    use HasPublicId;

    protected $guarded = ['*'];

    protected $attributes = ['status' => 'draft', 'audience' => 'all'];

    protected function casts(): array
    {
        return [
            'audience' => AnnouncementAudience::class,
            'status' => AnnouncementStatus::class,
            'plan_codes' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Display state: draft, scheduled, live, ended or archived. */
    public function state(?Carbon $now = null): string
    {
        $now ??= now();

        return match (true) {
            $this->status === AnnouncementStatus::Draft => 'draft',
            $this->status === AnnouncementStatus::Archived => 'archived',
            $this->starts_at->gt($now) => 'scheduled',
            $this->ends_at !== null && $this->ends_at->lte($now) => 'ended',
            default => 'live',
        };
    }
}
