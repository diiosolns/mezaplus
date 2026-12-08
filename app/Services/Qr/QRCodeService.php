<?php

namespace App\Services\Qr;

use App\Enums\Campaign\CampaignStatus;
use App\Enums\Qr\QrCodeStatus;
use App\Enums\Qr\QrCodeType;
use App\Enums\Restaurant\TableStatus;
use App\Enums\Tenancy\BranchStatus;
use App\Exceptions\Qr\QrRuleViolation;
use App\Models\Campaign\Campaign;
use App\Models\Qr\QrCode;
use App\Models\Restaurant\RestaurantTable;
use App\Models\Tenancy\Branch;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Billing\FeatureAccessService;
use App\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * SRS §10 QRCodeService::generate(tenant, configuration) and resolve(token) (ADR-0017).
 *
 * - Tokens are 20 base62 characters from random_bytes (about 119 bits), globally unique
 *   (unique index, retried on the rare collision) and permanent: never regenerated.
 * - Destinations are validated (type, branch and table of this restaurant, table in the
 *   branch) and fixed once created; the menu shown is resolved at every scan, so changing
 *   menus never needs a reprint. Codes are deactivated, never deleted.
 * - Active codes count against qr_codes.limit; create and reactivate reserve a place under
 *   the restaurant row lock.
 */
class QRCodeService
{
    public const LIMIT = 'qr_codes.limit';

    public const TOKEN_LENGTH = 20;

    private const ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
        private readonly FeatureAccessService $features,
    ) {}

    /**
     * @param  array{type?: mixed, name?: mixed, branch?: ?string, table?: ?string, campaign?: ?string, design?: ?array<string, mixed>}  $data
     *                                                                                                                                          branch/table/campaign are public ids
     */
    public function generate(array $data, User $actor): QrCode
    {
        $tenant = $this->context->tenantOrFail('create QR code');
        [$type, $branch, $table, $campaign] = $this->destination($data);
        $name = $this->name($data['name'] ?? null, $type, $branch, $table, $campaign);
        $design = QrDesign::fromInput($data['design'] ?? null);

        for ($attempt = 0; ; $attempt++) {
            try {
                return DB::transaction(function () use ($tenant, $type, $branch, $table, $campaign, $name, $design, $actor): QrCode {
                    $this->features->reserve($tenant, self::LIMIT);

                    $code = new QrCode;
                    $code->forceFill([
                        'public_token' => self::token(),
                        'type' => $type,
                        'branch_id' => $branch?->id,
                        'table_id' => $table?->id,
                        'campaign_id' => $campaign?->id,
                        'name' => $name,
                        'status' => QrCodeStatus::Active,
                        'design_settings' => $design->toArray(),
                        'created_by' => $actor->id,
                    ])->save();

                    $this->audit->record('qr.created', $code, ['type' => $type->value, 'name' => $name, 'branch' => $branch?->public_id, 'table' => $table?->public_id, 'campaign' => $campaign?->public_id], actor: $actor);

                    return $code;
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 2) {
                    throw $e;
                }
            }
        }
    }

    /**
     * One table code for every active table of the branch that has no active code yet
     * (printing a whole dining room at once). All places are reserved in one transaction:
     * either every code is created or none.
     *
     * @param  array<string, mixed>|null  $design
     * @return int codes created
     */
    public function generateForTables(Branch $branch, ?array $design, User $actor): int
    {
        $tenant = $this->context->tenantOrFail('create table QR codes');
        if ($branch->status !== BranchStatus::Active) {
            throw new QrRuleViolation(__('This branch is not active.'), 'branch');
        }
        $design = QrDesign::fromInput($design);

        return DB::transaction(function () use ($tenant, $branch, $design, $actor): int {
            $covered = QrCode::query()->where('branch_id', $branch->id)->whereNotNull('table_id')
                ->where('status', QrCodeStatus::Active->value)->pluck('table_id')->all();
            $tables = RestaurantTable::query()->where('branch_id', $branch->id)->where('status', TableStatus::Active->value)
                ->whereNotIn('id', $covered ?: [0])->orderBy('table_number')->get();
            if ($tables->isEmpty()) {
                return 0;
            }

            $this->features->reserve($tenant, self::LIMIT, $tables->count());

            foreach ($tables as $table) {
                $code = new QrCode;
                $code->forceFill([
                    'public_token' => self::token(),
                    'type' => QrCodeType::Table,
                    'branch_id' => $branch->id,
                    'table_id' => $table->id,
                    'name' => $this->name(null, QrCodeType::Table, $branch, $table),
                    'status' => QrCodeStatus::Active,
                    'design_settings' => $design->toArray(),
                    'created_by' => $actor->id,
                ])->save();
            }

            $this->audit->record('qr.table_codes_created', $branch, ['count' => $tables->count()], actor: $actor);

            return $tables->count();
        });
    }

    /**
     * Name and design only; the destination is printed and stays fixed (ADR-0017 §4).
     *
     * @param  array{name?: mixed, design?: ?array<string, mixed>}  $data
     */
    public function update(QrCode $code, array $data, User $actor): QrCode
    {
        $this->context->tenantOrFail('update QR code');
        $name = $this->cleanName($data['name'] ?? $code->name);
        $design = QrDesign::fromInput($data['design'] ?? $code->design_settings);

        return DB::transaction(function () use ($code, $name, $design, $actor): QrCode {
            $locked = QrCode::query()->whereKey($code->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill(['name' => $name, 'design_settings' => $design->toArray()])->save();
            $this->audit->record('qr.updated', $locked, ['name' => $name], actor: $actor);

            return $locked;
        });
    }

    public function deactivate(QrCode $code, User $actor): QrCode
    {
        $this->context->tenantOrFail('deactivate QR code');

        return DB::transaction(function () use ($code, $actor): QrCode {
            $locked = QrCode::query()->whereKey($code->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === QrCodeStatus::Active) {
                $locked->forceFill(['status' => QrCodeStatus::Inactive, 'deactivated_at' => now()])->save();
                $this->audit->record('qr.deactivated', $locked, ['name' => $locked->name], actor: $actor);
            }

            return $locked;
        });
    }

    public function activate(QrCode $code, User $actor): QrCode
    {
        $tenant = $this->context->tenantOrFail('activate QR code');

        return DB::transaction(function () use ($tenant, $code, $actor): QrCode {
            // Lock order as everywhere: restaurant row (reserve) first, then the code.
            // Eloquent value() applies the enum cast, so compare enums, not strings.
            if (QrCode::query()->whereKey($code->id)->value('status') === QrCodeStatus::Active) {
                return QrCode::query()->whereKey($code->id)->firstOrFail();
            }

            $this->features->reserve($tenant, self::LIMIT);
            $locked = QrCode::query()->whereKey($code->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== QrCodeStatus::Active) {
                $this->assertDestinationUsable($locked);
                $locked->forceFill(['status' => QrCodeStatus::Active, 'deactivated_at' => null])->save();
                $this->audit->record('qr.activated', $locked, ['name' => $locked->name], actor: $actor);
            }

            return $locked;
        });
    }

    /**
     * Finds the code printed with this token, in any restaurant (the token is the tenant
     * resolver for /q, SRS §02). Malformed tokens are refused before any query.
     */
    public function resolve(string $token): ?QrCode
    {
        if (! self::isWellFormed($token)) {
            return null;
        }

        return QrCode::acrossTenants()->with('tenant')->where('public_token', $token)->first();
    }

    public static function isWellFormed(string $token): bool
    {
        return preg_match('/^[0-9A-Za-z]{'.self::TOKEN_LENGTH.'}$/', $token) === 1;
    }

    /** Uniform base62 from a CSPRNG (rejection sampling avoids modulo bias). */
    public static function token(): string
    {
        $token = '';
        while (strlen($token) < self::TOKEN_LENGTH) {
            foreach (str_split(random_bytes(32)) as $byte) {
                $value = ord($byte);
                if ($value < 248) {
                    $token .= self::ALPHABET[$value % 62];
                    if (strlen($token) === self::TOKEN_LENGTH) {
                        break;
                    }
                }
            }
        }

        return $token;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: QrCodeType, 1: ?Branch, 2: ?RestaurantTable, 3: ?Campaign}
     */
    private function destination(array $data): array
    {
        $type = QrCodeType::tryFrom((string) ($data['type'] ?? ''));
        if ($type === null) {
            throw new QrRuleViolation(__('Choose what the QR code opens.'), 'type');
        }
        if (! $type->isEnabled()) {
            throw new QrRuleViolation(__('This kind of QR code is not available yet.'), 'type');
        }

        if ($type === QrCodeType::Campaign) {
            // An offer code opens the offer while it runs, otherwise the menu (ADR-0018 §16).
            if (! empty($data['branch']) || ! empty($data['table'])) {
                throw new QrRuleViolation(__('An offer code cannot point at a branch or table.'), 'type');
            }
            $campaign = empty($data['campaign']) ? null : Campaign::query()->where('public_id', (string) $data['campaign'])->first();
            if ($campaign === null) {
                throw new QrRuleViolation(__('Choose an offer of this restaurant.'), 'campaign');
            }
            if (in_array($campaign->status, [CampaignStatus::Ended, CampaignStatus::Archived], true)) {
                throw new QrRuleViolation(__('This offer has ended.'), 'campaign');
            }

            return [$type, null, null, $campaign];
        }
        if (! empty($data['campaign'])) {
            throw new QrRuleViolation(__('Only an offer code can point at an offer.'), 'campaign');
        }
        if ($type === QrCodeType::Loyalty) {
            // A loyalty code opens the loyalty page of the whole restaurant (ADR-0020 §17).
            $tenant = $this->context->tenantOrFail('loyalty QR code');
            if (! $this->features->enabled($tenant, 'loyalty.points.enabled') && ! $this->features->enabled($tenant, 'loyalty.visits.enabled')) {
                throw new QrRuleViolation(__('Your plan does not include loyalty.'), 'type');
            }
            if (! empty($data['branch']) || ! empty($data['table'])) {
                throw new QrRuleViolation(__('A loyalty code cannot point at a branch or table.'), 'type');
            }

            return [$type, null, null, null];
        }

        if ($type === QrCodeType::Feedback) {
            // A feedback code opens the feedback form, for the whole restaurant or one branch
            // (ADR-0021 §12). Feedback is on every plan.
            if (! empty($data['table'])) {
                throw new QrRuleViolation(__('A feedback code cannot point at a table.'), 'table');
            }
            if (empty($data['branch'])) {
                return [$type, null, null, null];
            }
            $branch = Branch::query()->where('public_id', (string) $data['branch'])->first();
            if ($branch === null) {
                throw new QrRuleViolation(__('Choose a branch of this restaurant.'), 'branch');
            }
            if ($branch->status !== BranchStatus::Active) {
                throw new QrRuleViolation(__('This branch is not active.'), 'branch');
            }

            return [$type, $branch, null, null];
        }

        if (! $type->needsBranch()) {
            if (! empty($data['branch']) || ! empty($data['table'])) {
                throw new QrRuleViolation(__('A whole-restaurant code cannot point at a branch or table.'), 'type');
            }

            return [$type, null, null, null];
        }

        $branch = empty($data['branch']) ? null : Branch::query()->where('public_id', (string) $data['branch'])->first();
        if ($branch === null) {
            throw new QrRuleViolation(__('Choose a branch of this restaurant.'), 'branch');
        }
        if ($branch->status !== BranchStatus::Active) {
            throw new QrRuleViolation(__('This branch is not active.'), 'branch');
        }

        if ($type === QrCodeType::Branch) {
            if (! empty($data['table'])) {
                throw new QrRuleViolation(__('A branch code cannot point at a table.'), 'table');
            }

            return [$type, $branch, null, null];
        }

        $table = empty($data['table']) ? null : RestaurantTable::query()
            ->where('public_id', (string) $data['table'])->where('branch_id', $branch->id)->first();
        if ($table === null) {
            throw new QrRuleViolation(__('Choose a table of this branch.'), 'table');
        }
        if ($table->status !== TableStatus::Active) {
            throw new QrRuleViolation(__('This table is not active.'), 'table');
        }

        return [$type, $branch, $table, null];
    }

    private function assertDestinationUsable(QrCode $code): void
    {
        if ($code->branch_id !== null && Branch::query()->whereKey($code->branch_id)->value('status') !== BranchStatus::Active) {
            throw new QrRuleViolation(__('Activate the branch before this QR code.'), 'status');
        }
        if ($code->table_id !== null && RestaurantTable::query()->whereKey($code->table_id)->value('status') !== TableStatus::Active) {
            throw new QrRuleViolation(__('Activate the table before this QR code.'), 'status');
        }
        if ($code->campaign_id !== null && in_array(Campaign::query()->whereKey($code->campaign_id)->value('status'), [CampaignStatus::Ended, CampaignStatus::Archived], true)) {
            throw new QrRuleViolation(__('This offer has ended.'), 'status');
        }
    }

    private function name(mixed $name, QrCodeType $type, ?Branch $branch, ?RestaurantTable $table, ?Campaign $campaign = null): string
    {
        if (is_string($name) && trim($name) !== '') {
            return $this->cleanName($name);
        }

        return match ($type) {
            QrCodeType::Table => mb_substr($branch?->name.' · '.__('Table :number', ['number' => $table?->table_number]), 0, 80),
            QrCodeType::Branch => mb_substr((string) $branch?->name, 0, 80),
            QrCodeType::Campaign => mb_substr(__('Offer').' · '.$campaign?->name, 0, 80),
            QrCodeType::Loyalty => __('Loyalty programme'),
            QrCodeType::Feedback => mb_substr(__('Feedback').($branch !== null ? ' · '.$branch->name : ''), 0, 80),
            default => __('Restaurant menu'),
        };
    }

    private function cleanName(mixed $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name) ?? '');
        if ($name === '') {
            throw new QrRuleViolation(__('Enter a name.'), 'name');
        }
        if (mb_strlen($name) > 80) {
            throw new QrRuleViolation(__('The name may have at most :max characters.', ['max' => 80]), 'name');
        }

        return $name;
    }
}
