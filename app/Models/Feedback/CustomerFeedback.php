<?php

namespace App\Models\Feedback;

use App\Enums\Feedback\FeedbackStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Customer\Customer;
use App\Models\Tenancy\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * SRS §07.8 customer_feedback (ADR-0021 §9–10): private to the restaurant, never shown
 * publicly; the rating is kept when a customer is erased, the comment is emptied.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $public_id
 * @property int|null $branch_id
 * @property int|null $customer_id
 * @property int|null $visitor_id
 * @property int|null $qr_code_id
 * @property int $rating
 * @property string|null $comment
 * @property bool $wants_reply
 * @property string $locale
 * @property FeedbackStatus $status
 * @property string|null $dedupe_key
 * @property Carbon $submitted_at
 * @property Carbon|null $read_at
 * @property Carbon|null $responded_at
 * @property Carbon|null $hidden_at
 * @property int|null $hidden_by
 * @property string|null $hidden_reason
 * @property Carbon|null $comment_erased_at
 */
class CustomerFeedback extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $table = 'customer_feedback';

    protected $guarded = ['*'];

    protected $attributes = ['status' => 'new', 'wants_reply' => false];

    protected function casts(): array
    {
        return [
            'status' => FeedbackStatus::class,
            'rating' => 'integer',
            'wants_reply' => 'boolean',
            'submitted_at' => 'datetime',
            'read_at' => 'datetime',
            'responded_at' => 'datetime',
            'hidden_at' => 'datetime',
            'comment_erased_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function hiddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hidden_by');
    }

    /** @return HasMany<FeedbackResponse, $this> */
    public function responses(): HasMany
    {
        return $this->hasMany(FeedbackResponse::class, 'feedback_id')->orderBy('id');
    }
}
