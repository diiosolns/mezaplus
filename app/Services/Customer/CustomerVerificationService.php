<?php

namespace App\Services\Customer;

use App\DTOs\Customer\IssuedChallenge;
use App\DTOs\Customer\VerifiedCustomer;
use App\Enums\Customer\ConsentType;
use App\Enums\Customer\CustomerStatus;
use App\Enums\Customer\VerificationChannel;
use App\Exceptions\Customer\CustomerRejected;
use App\Models\Customer\Customer;
use App\Models\Customer\CustomerVerificationChallenge;
use App\Models\Notification\NotificationLog;
use App\Models\Tenancy\Tenant;
use App\Services\Audit\AuditService;
use App\Services\Notification\VerificationCodeSender;
use App\Support\Customer\ContactIdentity;
use App\Support\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * SRS §10 CustomerVerificationService (ADR-0019 §1–4, §12): sign-in and registration by a
 * one-time code sent to a phone or an email address. There are no passwords; registering is
 * the first successful verification.
 *
 * request():
 * - the address is normalised (ContactIdentity) and looked up by its blind index only;
 * - throttled per address (a new code after `resend_seconds`, at most `per_destination` codes
 *   in `per_destination_minutes`) on top of the per-IP rate limiter;
 * - earlier open codes for the address are invalidated; the new code is stored only as an
 *   HMAC bound to the challenge, and the challenge is bound to the browser (binding secret in
 *   an HttpOnly cookie);
 * - the answer never says whether an account exists: a blocked customer gets a challenge too,
 *   but no code is sent.
 *
 * confirm():
 * - the challenge row is locked; a wrong code counts an attempt (committed even though the
 *   confirmation fails) and the challenge dies after `max_attempts`; an expired, used,
 *   replaced or foreign challenge gives the same "invalid or expired" answer;
 * - on success the challenge is spent, the customer is created or found and its channel marked
 *   verified, the privacy-notice consent recorded (and marketing consent if ticked), all in one
 *   transaction.
 */
class CustomerVerificationService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly VerificationCodeSender $sender,
        private readonly CustomerService $customers,
        private readonly AuditService $audit,
    ) {}

    /** @return list<VerificationChannel> */
    public function channels(): array
    {
        return $this->sender->channels();
    }

    /** @throws CustomerRejected */
    public function request(Tenant $tenant, VerificationChannel $channel, mixed $address, string $locale): IssuedChallenge
    {
        $this->context->tenantOrFail('request verification');
        if (! $this->sender->available($channel)) {
            throw new CustomerRejected('channel', __('This way of signing in is not available. Choose another one.'), 'channel');
        }

        $identity = ContactIdentity::for($channel, $address)
            ?? throw new CustomerRejected('address', $channel === VerificationChannel::Sms
                ? __('Enter a mobile number such as 0712 345 678 or +255 712 345 678.')
                : __('Enter a valid email address.'), 'address');
        $hash = $identity->hash($tenant->id);
        $now = now();

        $recent = CustomerVerificationChallenge::query()->where('destination_hash', $hash)
            ->where('created_at', '>=', $now->copy()->subMinutes((int) config('customers.verification.per_destination_minutes', 10)))
            ->orderByDesc('id')->get(['id', 'created_at']);
        if ($recent->isNotEmpty() && $recent->first()->created_at->gt($now->copy()->subSeconds((int) config('customers.verification.resend_seconds', 60)))) {
            throw new CustomerRejected('throttled', __('A code was sent a moment ago. Please wait a minute before asking for another one.'));
        }
        if ($recent->count() >= (int) config('customers.verification.per_destination', 3)) {
            throw new CustomerRejected('throttled', __('Too many codes were asked for. Please try again in a few minutes.'));
        }

        $customer = Customer::query()->where($channel === VerificationChannel::Sms ? 'phone_hash' : 'email_hash', $hash)->first();
        $code = self::code();
        $binding = Str::random(40);

        $challenge = DB::transaction(function () use ($channel, $identity, $hash, $customer, $binding, $code, $now): CustomerVerificationChallenge {
            CustomerVerificationChallenge::query()->where('destination_hash', $hash)->whereNull('verified_at')->whereNull('invalidated_at')
                ->where('expires_at', '>', $now)->update(['invalidated_at' => $now]);

            $publicId = (string) Str::ulid();
            $challenge = new CustomerVerificationChallenge;
            $challenge->forceFill([
                'public_id' => $publicId,
                'customer_id' => $customer?->id,
                'channel' => $channel,
                'destination_hash' => $hash,
                'destination_hint' => $identity->masked(),
                'destination_ciphertext' => $identity->value,
                'code_hash' => self::codeHash($publicId, $code),
                'binding_hash' => hash('sha256', $binding),
                'attempts' => 0,
                'expires_at' => $now->copy()->addMinutes((int) config('customers.verification.code_minutes', 10)),
            ])->save();

            return $challenge;
        }, 3);

        if ($customer !== null && $customer->status !== CustomerStatus::Active) {
            $this->sender->skipped($tenant->id, $identity, $customer->id, 'customer_'.$customer->status->value);
        } else {
            $this->sender->send($tenant->id, $identity, $code, $customer?->id, $tenant->name, $locale);
        }

        return new IssuedChallenge($challenge, $binding);
    }

    /**
     * @param  array{privacy?: mixed, marketing?: mixed, name?: mixed}  $answers
     *
     * @throws CustomerRejected
     */
    public function confirm(Tenant $tenant, mixed $challengeId, mixed $binding, mixed $code, array $answers): VerifiedCustomer
    {
        $this->context->tenantOrFail('confirm verification');
        $invalid = new CustomerRejected('invalid_code', __('This code is not valid or has expired. Check it or ask for a new one.'), 'code');

        $code = is_string($code) ? preg_replace('/\s+/', '', $code) : null;
        $length = (int) config('customers.verification.code_length', 6);
        if (! is_string($challengeId) || preg_match('/^[0-9A-Z]{26}$/', $challengeId) !== 1
            || ! is_string($binding) || preg_match('/^[A-Za-z0-9]{40}$/', $binding) !== 1
            || ! is_string($code) || preg_match('/^\d{'.$length.'}$/', $code) !== 1) {
            throw $invalid;
        }
        if (! filter_var($answers['privacy'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw new CustomerRejected('consent', __('Please accept the privacy notice to continue.'), 'privacy');
        }
        $name = $this->customers->cleanName($answers['name'] ?? null);
        $marketing = filter_var($answers['marketing'] ?? false, FILTER_VALIDATE_BOOLEAN);

        for ($attempt = 0; ; $attempt++) {
            try {
                $outcome = DB::transaction(function () use ($challengeId, $binding, $code, $name, $marketing): VerifiedCustomer|string {
                    $challenge = CustomerVerificationChallenge::query()->where('public_id', $challengeId)->lockForUpdate()->first();
                    $now = now();
                    if ($challenge === null || ! $challenge->isOpenAt($now) || ! hash_equals($challenge->binding_hash, hash('sha256', $binding))) {
                        return 'invalid';
                    }

                    if (! hash_equals($challenge->code_hash, self::codeHash($challenge->public_id, $code))) {
                        $attempts = $challenge->attempts + 1;
                        $challenge->forceFill([
                            'attempts' => $attempts,
                            'invalidated_at' => $attempts >= (int) config('customers.verification.max_attempts', 5) ? $now : null,
                        ])->save();

                        return 'wrong';
                    }

                    $challenge->forceFill(['verified_at' => $now])->save();

                    return $this->verified($challenge, $name, $marketing, $now);
                }, 3);
            } catch (UniqueConstraintViolationException $e) {
                // The same address was registered by a parallel confirmation: find it again.
                if ($attempt >= 1) {
                    throw $e;
                }

                continue;
            }

            break;
        }

        if ($outcome === 'blocked') {
            throw new CustomerRejected('blocked', __('This account cannot be used. Please speak to the restaurant.'));
        }
        if (is_string($outcome)) {
            throw $invalid;
        }

        $this->audit->record($outcome->isNew ? 'customer.registered' : 'customer.verified', $outcome->customer,
            ['channel' => $outcome->channel->value], actorType: 'customer', actorId: $outcome->customer->id);

        return $outcome;
    }

    private function verified(CustomerVerificationChallenge $challenge, ?string $name, bool $marketing, CarbonInterface $now): VerifiedCustomer|string
    {
        $column = $challenge->channel === VerificationChannel::Sms ? 'phone' : 'email';
        $customer = Customer::query()->where($column.'_hash', $challenge->destination_hash)->lockForUpdate()->first();
        $isNew = $customer === null;

        if ($customer !== null && $customer->status !== CustomerStatus::Active) {
            return 'blocked';
        }

        if ($customer === null) {
            $customer = new Customer;
            $customer->forceFill([
                $column.'_hash' => $challenge->destination_hash,
                $column.'_ciphertext' => $challenge->destination_ciphertext,
                'name' => $name,
                'registered_at' => $now,
                'status' => CustomerStatus::Active,
            ]);
        } elseif ($name !== null && $customer->name === null) {
            $customer->name = $name;
        }
        $customer->forceFill([$column.'_verified_at' => $customer->{$column.'_verified_at'} ?? $now, 'last_seen_at' => $now])->save();

        $this->customers->grantConsent($customer, ConsentType::Service, 'portal', $now);
        if ($marketing) {
            $this->customers->grantConsent($customer, ConsentType::Marketing, 'portal', $now);
        }
        if ($challenge->customer_id === null) {
            $challenge->forceFill(['customer_id' => $customer->id])->save();
            // The code sent to a new address was logged before the customer existed: attach that
            // log line so erasure can find and empty it later.
            NotificationLog::query()->where('tenant_id', $challenge->tenant_id)->where('recipient_type', 'customer')
                ->whereNull('recipient_id')->where('purpose', VerificationCodeSender::PURPOSE)
                ->where('destination_hint', $challenge->destination_hint)->where('created_at', '>=', $challenge->created_at)
                ->update(['recipient_id' => $customer->id]);
        }

        return new VerifiedCustomer($customer, $isNew, $challenge->channel);
    }

    private static function code(): string
    {
        $length = (int) config('customers.verification.code_length', 6);

        return str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
    }

    private static function codeHash(string $challengeId, string $code): string
    {
        return hash_hmac('sha256', 'customer-code|'.$challengeId.'|'.$code, (string) config('app.key'));
    }
}
