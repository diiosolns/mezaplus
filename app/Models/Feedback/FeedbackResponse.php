<?php

namespace App\Models\Feedback;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * SRS §07.8 feedback_responses (ADR-0021 §10): a staff reply, shown to a signed-in customer
 * on their account and emailed only when they asked for a reply.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $public_id
 * @property int $feedback_id
 * @property int|null $user_id
 * @property string $response
 * @property Carbon|null $notified_at
 * @property Carbon $created_at
 */
class FeedbackResponse extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['notified_at' => 'datetime'];
    }

    public function feedback(): BelongsTo
    {
        return $this->belongsTo(CustomerFeedback::class, 'feedback_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
