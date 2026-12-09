<?php

namespace App\Services\Customer;

use App\Enums\Customer\ConsentType;
use App\Enums\Customer\CustomerStatus;
use App\Enums\Customer\VerificationChannel;
use App\Exceptions\Customer\CustomerRejected;
use App\Models\Customer\Customer;
use App\Models\Customer\CustomerConsent;
use App\Models\Qr\VisitorSession;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Services\Audit\AuditService;
use App\Support\Customer\ContactIdentity;
use App\Support\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * SRS §10 CustomerService (ADR-0019 §4–7, §10–11): the customer's own profile and consents,
 * staff search and management, and the rotating visit code shown at the till.
 *
 * - The customer may set their name at any time and their birthday (month and day) once;
 *   afterwards only staff with customers.manage can change it, so a birthday cannot be moved
 *   to claim a birthday offer.
 * - Consents are history: withdrawing sets revoked_at, granting again adds a row with the
 *   current policy version. Marketing consent is never needed for an account.
 * - Staff search is by exact phone or email (through the blind index) or by name; it never
 *   lists erased customers' details.
 */
class CustomerService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantAccessService $access,
        private readonly AuditService $audit,
        private readonly CustomerSessionService $sessions,
    ) {}

    public function cleanName(mixed $name): ?string
    {
        if ($name === null) {
            return null;
        }
        $name = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $name)) ?? '');
        if ($name === '') {
            return null;
        }
        if (mb_strlen($name) > 80) {
            throw new CustomerRejected('name', __('Use at most 80 characters for the name.'), 'name');
        }

        return $name;
    }

    /**
     * The customer's own changes on the portal.
     *
     * @param  array{name?: mixed, birth_month?: mixed, birth_day?: mixed}  $data
     *
     * @throws CustomerRejected
     */
    public function updateProfile(Customer $customer, array $data): Customer
    {
        $this->context->tenantOrFail('update customer profile');
        $name = $this->cleanName($data['name'] ?? null);
        $birthday = self::birthday($data['birth_month'] ?? null, $data['birth_day'] ?? null);

        return DB::transaction(function () use ($customer, $name, $birthday): Customer {
            $locked = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $changes = ['name' => $name];
            if ($birthday !== null) {
                if ($locked->hasBirthday() && [$locked->birth_month, $locked->birth_day] !== $birthday) {
                    throw new CustomerRejected('birthday_locked', __('Your birthday is already saved. Ask the restaurant to correct it.'), 'birth_month');
                }
                if (! $locked->hasBirthday()) {
                    $changes += ['birth_month' => $birthday[0], 'birth_day' => $birthday[1], 'birthday_set_at' => now()];
                }
            }
            $locked->forceFill($changes)->save();
            $this->audit->record('customer.profile_updated', $locked, ['fields' => array_keys($locked->getChanges())],
                actorType: 'customer', actorId: $locked->id);

            return $locked;
        });
    }

    /**
     * Staff changes (customers.manage): name and birthday (resetting birthday_set_at).
     *
     * @param  array{name?: mixed, birth_month?: mixed, birth_day?: mixed}  $data
     */
    public function staffUpdate(Customer $customer, array $data, User $actor): Customer
    {
        $this->authorize($actor, 'customers.manage');
        $this->assertNotErased($customer);
        $name = $this->cleanName($data['name'] ?? null);
        $birthday = self::birthday($data['birth_month'] ?? null, $data['birth_day'] ?? null);

        return DB::transaction(function () use ($customer, $name, $birthday, $actor): Customer {
            $locked = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $changes = ['name' => $name];
            if ($birthday === null) {
                $changes += ['birth_month' => null, 'birth_day' => null, 'birthday_set_at' => null];
            } elseif ([$locked->birth_month, $locked->birth_day] !== $birthday) {
                $changes += ['birth_month' => $birthday[0], 'birth_day' => $birthday[1], 'birthday_set_at' => now()];
            }
            $locked->forceFill($changes)->save();
            $this->audit->record('customer.updated', $locked, ['fields' => array_keys($locked->getChanges())], actor: $actor);

            return $locked;
        });
    }

    public function setBlocked(Customer $customer, bool $blocked, User $actor): Customer
    {
        $this->authorize($actor, 'customers.manage');
        $this->assertNotErased($customer);

        return DB::transaction(function () use ($customer, $blocked, $actor): Customer {
            $locked = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill(['status' => $blocked ? CustomerStatus::Blocked : CustomerStatus::Active])->save();
            if ($blocked) {
                $this->sessions->endAll($locked);
            }
            $this->audit->record($blocked ? 'customer.blocked' : 'customer.unblocked', $locked, [], actor: $actor);

            return $locked;
        });
    }

    /** Records a consent with the current policy version, unless an identical one is active. */
    public function grantConsent(Customer $customer, ConsentType $type, string $source, ?CarbonInterface $at = null): CustomerConsent
    {
        $at ??= now();
        $version = (string) config('customers.policy_version');
        $active = CustomerConsent::query()->where('customer_id', $customer->id)->where('consent_type', $type->value)
            ->whereNull('revoked_at')->lockForUpdate()->first();
        if ($active !== null && $active->policy_version === $version) {
            return $active;
        }
        $active?->forceFill(['revoked_at' => $at])->save();

        $consent = new CustomerConsent;
        $consent->forceFill([
            'customer_id' => $customer->id,
            'consent_type' => $type,
            'policy_version' => $version,
            'source' => $source,
            'granted_at' => $at,
        ])->save();

        return $consent;
    }

    /** The customer's own consent choice on the portal (marketing only: service is the account itself). */
    public function setMarketingConsent(Customer $customer, bool $granted): void
    {
        $this->context->tenantOrFail('change consent');
        DB::transaction(function () use ($customer, $granted): void {
            Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            if ($granted) {
                $this->grantConsent($customer, ConsentType::Marketing, 'portal');
            } else {
                $this->withdrawConsent($customer, ConsentType::Marketing);
            }
            $this->audit->record($granted ? 'customer.consent_granted' : 'customer.consent_withdrawn', $customer,
                ['type' => ConsentType::Marketing->value, 'policy_version' => (string) config('customers.policy_version')],
                actorType: 'customer', actorId: $customer->id);
        });
    }

    public function withdrawConsent(Customer $customer, ConsentType $type, ?CarbonInterface $at = null): int
    {
        return CustomerConsent::query()->where('customer_id', $customer->id)->where('consent_type', $type->value)
            ->whereNull('revoked_at')->update(['revoked_at' => $at ?? now(), 'updated_at' => now()]);
    }

    public function hasMarketingConsent(Customer $customer): bool
    {
        return $customer->hasActiveConsent(ConsentType::Marketing);
    }

    /** Links the browser's anonymous visitor session to the customer after verification. */
    public function linkVisitor(Customer $customer, ?int $visitorId): void
    {
        if ($visitorId !== null) {
            VisitorSession::query()->whereKey($visitorId)->update(['customer_id' => $customer->id]);
        }
    }

    /**
     * The code the customer shows at the till (ADR-0019 §11): six characters, valid for
     * `visit_code.minutes`, stored only as an HMAC. Asking again while it is valid gives a new one.
     */
    public function visitCode(Customer $customer): string
    {
        $this->context->tenantOrFail('visit code');
        for ($attempt = 0; ; $attempt++) {
            $code = self::randomCode((int) config('customers.visit_code.length', 6));
            try {
                Customer::query()->whereKey($customer->id)->update([
                    'visit_code_hash' => self::visitCodeHash($customer->tenant_id, $code),
                    'visit_code_expires_at' => now()->addMinutes((int) config('customers.visit_code.minutes', 10)),
                ]);

                return $code;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 3) {
                    throw $e;
                }
            }
        }
    }

    /** The active customer showing this visit code now, or null. */
    public function findByVisitCode(mixed $code): ?Customer
    {
        $tenantId = $this->context->tenantOrFail('find visit code')->id;
        $code = is_string($code) ? strtoupper(str_replace([' ', '-'], '', $code)) : '';
        $length = (int) config('customers.visit_code.length', 6);
        if (preg_match('/^[0-9A-Z]{'.$length.'}$/', $code) !== 1) {
            return null;
        }
        $code = strtr($code, ['O' => '0', 'I' => '1', 'L' => '1']);

        return Customer::query()->where('visit_code_hash', self::visitCodeHash($tenantId, $code))
            ->where('visit_code_expires_at', '>', now())->where('status', CustomerStatus::Active->value)->first();
    }

    /**
     * Staff search (customers.view): exact phone or email through the blind index, else a name
     * prefix. Erased customers are never matched by contact.
     *
     * @return Builder<Customer>
     */
    public function search(?string $term): Builder
    {
        $tenantId = $this->context->tenantOrFail('search customers')->id;
        $query = Customer::query();
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        if (str_contains($term, '@')) {
            $identity = ContactIdentity::email($term);

            return $query->where('email_hash', $identity?->hash($tenantId) ?? '-');
        }
        if (($identity = ContactIdentity::phone($term)) !== null) {
            return $query->where('phone_hash', $identity->hash($tenantId));
        }

        return $query->where('name', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($term, 0, 80)).'%');
    }

    /**
     * The verified channels of the customer, for display.
     *
     * @return list<VerificationChannel>
     */
    public function verifiedChannels(Customer $customer): array
    {
        return array_values(array_filter([
            $customer->phone_verified_at !== null ? VerificationChannel::Sms : null,
            $customer->email_verified_at !== null ? VerificationChannel::Email : null,
        ]));
    }

    /** @return array{0: int, 1: int}|null month and day, or null when both are empty */
    public static function birthday(mixed $month, mixed $day): ?array
    {
        $month = $month === null || $month === '' ? null : filter_var($month, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 12]]);
        $day = $day === null || $day === '' ? null : filter_var($day, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 31]]);
        if ($month === null && $day === null) {
            return null;
        }
        if (! is_int($month) || ! is_int($day) || ! checkdate($month, $day, 2024)) {
            throw new CustomerRejected('birthday', __('Choose a valid birthday (month and day).'), 'birth_month');
        }

        return [$month, $day];
    }

    private function authorize(User $actor, string $permission): void
    {
        if (! $this->access->can($actor, $permission)) {
            throw new CustomerRejected('forbidden', __('You are not allowed to do this.'));
        }
    }

    private function assertNotErased(Customer $customer): void
    {
        if ($customer->status === CustomerStatus::Erased) {
            throw new CustomerRejected('erased', __('This customer has been erased.'));
        }
    }

    private static function randomCode(int $length): string
    {
        $alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= $alphabet[random_int(0, 31)];
        }

        return $code;
    }

    private static function visitCodeHash(int $tenantId, string $code): string
    {
        return hash_hmac('sha256', 'visit-code|'.$tenantId.'|'.$code, (string) config('app.key'));
    }
}
