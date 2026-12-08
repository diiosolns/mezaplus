<?php

namespace App\Models\Customer;

use App\Enums\Customer\VerificationChannel;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * SRS §07.8 customer_verification_challenges (ADR-0019 §2–3). Neither the code nor the address
 * is stored in clear (the address is encrypted, the code only hashed); the challenge is bound to the requesting browser (binding_hash).
 *
 * @property int $id
 * @property string $public_id
 * @property int|null $customer_id
 * @property VerificationChannel $channel
 * @property string $destination_hash
 * @property string $destination_hint
 * @property string $destination_ciphertext decrypted address (E.164 or email)
 * @property string $code_hash
 * @property string $binding_hash
 * @property int $attempts
 * @property Carbon $expires_at
 * @property Carbon|null $verified_at
 * @property Carbon|null $invalidated_at
 * @property Carbon $created_at
 */
class CustomerVerificationChallenge extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $guarded = ['*'];

    protected $hidden = ['destination_hash', 'destination_ciphertext', 'code_hash', 'binding_hash'];

    protected function casts(): array
    {
        return [
            'channel' => VerificationChannel::class,
            'destination_ciphertext' => 'encrypted',
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
            'invalidated_at' => 'datetime',
        ];
    }

    public function isOpenAt(CarbonInterface $at): bool
    {
        return $this->verified_at === null && $this->invalidated_at === null && $this->expires_at->gt($at);
    }
}
