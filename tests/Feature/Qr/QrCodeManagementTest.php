<?php

namespace Tests\Feature\Qr;

use App\Enums\Qr\QrCodeStatus;
use App\Enums\Restaurant\TableStatus;
use App\Exceptions\Access\BranchProtected;
use App\Exceptions\Billing\QuotaExceeded;
use App\Exceptions\Qr\QrRuleViolation;
use App\Exceptions\Restaurant\RestaurantRuleViolation;
use App\Livewire\Tenant\Qr\QRCodeGenerator;
use App\Models\Audit\ActivityLog;
use App\Models\Qr\QrCode;
use App\Models\Restaurant\RestaurantTable;
use App\Services\Qr\QRCodeService;
use App\Services\Restaurant\TableService;
use App\Services\Tenancy\BranchService;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** Phase 07 QR code management (ADR-0017): destinations, tokens, quota, scope, lifecycle. */
class QrCodeManagementTest extends TestCase
{
    use BuildsPortal, RefreshDatabase;

    public function test_owner_creates_codes_with_permanent_random_tokens_through_the_generator(): void
    {
        $live = $this->livePortal('qr-owner');
        $r = $live['r'];
        app(TenantContext::class)->set($r->tenant, $r->membership);

        Livewire::actingAs($r->owner)->test(QRCodeGenerator::class)
            ->set('type', 'table')->set('branch', $r->branch->public_id)->set('table', $live['table']->public_id)
            ->set('foreground', '#1a3d2e')->set('label', 'Window seat')
            ->assertSee('<svg', false)
            ->call('save')->assertHasNoErrors()->assertRedirect(route('tenant.qr-codes.index', $r->tenant));

        Livewire::actingAs($r->owner)->test(QRCodeGenerator::class)
            ->set('type', 'restaurant')->set('name', 'Front window')->call('save')->assertHasNoErrors();

        $codes = $this->inTenant($r->tenant, fn () => QrCode::query()->orderBy('id')->get());
        $this->assertCount(2, $codes);
        [$table, $restaurant] = [$codes[0], $codes[1]];
        $this->assertSame('table', $table->type->value);
        $this->assertSame($live['table']->id, $table->table_id);
        $this->assertSame('Main Branch · Table T1', $table->name);
        // MySQL 8 normalises JSON key order (MariaDB keeps it); compare by key, values strictly.
        $design = $table->design_settings;
        ksort($design);
        $this->assertSame(['caption' => true, 'foreground' => '#1a3d2e', 'label' => 'Window seat', 'logo' => true], $design);
        $this->assertNull($restaurant->branch_id);
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^[0-9A-Za-z]{20}$/', $code->public_token);
            $this->assertSame(url('/q/'.$code->public_token), $code->url());
        }
        $this->assertNotSame($table->public_token, $restaurant->public_token);
        $this->assertSame(2, ActivityLog::query()->where('tenant_id', $r->tenant->id)->where('action', 'qr.created')->count());

        // Editing changes name and design only: the printed token and destination stay.
        $this->inTenant($r->tenant, fn () => app(QRCodeService::class)->update($table, ['name' => 'T1 door', 'design' => ['foreground' => '#000000']], $r->owner));
        $fresh = $this->inTenant($r->tenant, fn () => $table->fresh());
        $this->assertSame([$table->public_token, $table->table_id, 'T1 door'], [$fresh->public_token, $fresh->table_id, $fresh->name]);
    }

    public function test_tokens_are_well_formed_and_unique(): void
    {
        $tokens = array_map(fn () => QRCodeService::token(), range(1, 2000));
        $this->assertCount(2000, array_unique($tokens));
        foreach ($tokens as $token) {
            $this->assertTrue(QRCodeService::isWellFormed($token));
        }
        $this->assertFalse(QRCodeService::isWellFormed('short'));
        $this->assertFalse(QRCodeService::isWellFormed(str_repeat('a', 19).'-'));
    }

    public function test_destinations_are_validated(): void
    {
        $live = $this->livePortal('qr-destinations');
        $r = $live['r'];
        $other = $this->livePortal('qr-elsewhere');
        $second = $this->addBranch($r->tenant, 'Harbour');
        $secondTable = $this->inTenant($r->tenant, fn () => app(TableService::class)->create($second, ['table_number' => 'H1'], $r->owner));

        $cases = [
            'unknown type' => [['type' => 'menu'], 'type'],
            'campaign without an offer' => [['type' => 'campaign'], 'campaign'],
            'restaurant with branch' => [['type' => 'restaurant', 'branch' => $r->branch->public_id], 'type'],
            'branch missing' => [['type' => 'branch'], 'branch'],
            'other restaurant branch' => [['type' => 'branch', 'branch' => $other['r']->branch->public_id], 'branch'],
            'branch with table' => [['type' => 'branch', 'branch' => $r->branch->public_id, 'table' => $live['table']->public_id], 'table'],
            'table of another branch' => [['type' => 'table', 'branch' => $r->branch->public_id, 'table' => $secondTable->public_id], 'table'],
            'other restaurant table' => [['type' => 'table', 'branch' => $r->branch->public_id, 'table' => $other['table']->public_id], 'table'],
            'bad colour' => [['type' => 'restaurant', 'design' => ['foreground' => 'red']], 'design.foreground'],
            'low contrast' => [['type' => 'restaurant', 'design' => ['foreground' => '#ffcc00']], 'design.foreground'],
            'long label' => [['type' => 'restaurant', 'design' => ['label' => str_repeat('x', 41)]], 'design.label'],
            'long name' => [['type' => 'restaurant', 'name' => str_repeat('x', 81)], 'name'],
        ];
        foreach ($cases as $case => [$data, $field]) {
            try {
                $this->qr($r, $data);
                $this->fail("Accepted: $case");
            } catch (QrRuleViolation $e) {
                $this->assertSame($field, $e->field, $case);
            }
        }

        $this->inTenant($r->tenant, fn () => app(TableService::class)->setStatus($live['table'], TableStatus::Inactive, $r->owner));
        $this->expectException(QrRuleViolation::class);
        $this->qr($r, ['type' => 'table', 'branch' => $r->branch->public_id, 'table' => $live['table']->public_id]);
    }

    public function test_the_database_refuses_invalid_and_cross_tenant_destinations(): void
    {
        $live = $this->livePortal('qr-db');
        $other = $this->livePortal('qr-db-other');
        $row = fn (array $over) => array_merge([
            'tenant_id' => $live['r']->tenant->id, 'public_id' => (string) Str::ulid(),
            'public_token' => QRCodeService::token(), 'type' => 'table', 'branch_id' => $live['r']->branch->id,
            'table_id' => $live['table']->id, 'name' => 'x', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ], $over);

        $refused = [
            'table without branch' => ['branch_id' => null],
            'restaurant with branch' => ['type' => 'restaurant', 'table_id' => null],
            'branch with table' => ['type' => 'branch'],
            'other tenant table' => ['table_id' => $other['table']->id],
            'other tenant branch' => ['type' => 'branch', 'branch_id' => $other['r']->branch->id, 'table_id' => null],
        ];
        foreach ($refused as $case => $over) {
            try {
                DB::transaction(fn () => DB::table('qr_codes')->insert($row($over)));
                $this->fail("Database accepted: $case");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }

        $token = QRCodeService::token();
        DB::table('qr_codes')->insert($row(['public_token' => $token]));
        $this->expectException(QueryException::class);
        DB::table('qr_codes')->insert($row(['public_token' => $token, 'tenant_id' => $other['r']->tenant->id, 'branch_id' => $other['r']->branch->id, 'table_id' => $other['table']->id]));
    }

    public function test_tokens_differ_only_by_case_are_distinct(): void
    {
        $live = $this->livePortal('qr-case');
        $code = $this->tableCode($live);
        $swapped = strtr($code->public_token, 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ', 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz');
        if ($swapped === $code->public_token) {
            $this->markTestSkipped('Token has no letters.');
        }
        $this->assertNull(app(QRCodeService::class)->resolve($swapped));
        $this->assertTrue(app(QRCodeService::class)->resolve($code->public_token)?->is($code));
    }

    public function test_quota_counts_active_codes_and_bulk_creation_is_all_or_nothing(): void
    {
        $live = $this->livePortal('qr-quota');
        $r = $live['r'];
        $this->setQrLimit($r, 3);
        $first = $this->tableCode($live);
        $this->qr($r, ['type' => 'restaurant']);
        $this->inTenant($r->tenant, fn () => app(TableService::class)->createRange($r->branch, 2, 4, 'T', null, $r->owner));

        // Three tables without codes but only one place left: nothing is created.
        try {
            $this->inTenant($r->tenant, fn () => app(QRCodeService::class)->generateForTables($r->branch, null, $r->owner));
            $this->fail('Bulk creation exceeded the limit');
        } catch (QuotaExceeded) {
            $this->assertSame(2, $this->inTenant($r->tenant, fn () => QrCode::query()->count()));
        }

        $this->qr($r, ['type' => 'branch', 'branch' => $r->branch->public_id]);
        try {
            $this->qr($r, ['type' => 'restaurant']);
            $this->fail('Created a code over the limit');
        } catch (QuotaExceeded) {
            $this->addToAssertionCount(1);
        }

        // Deactivating frees a place; reactivating needs one.
        $this->inTenant($r->tenant, fn () => app(QRCodeService::class)->deactivate($first, $r->owner));
        $spare = $this->qr($r, ['type' => 'restaurant']);
        try {
            $this->inTenant($r->tenant, fn () => app(QRCodeService::class)->activate($first, $r->owner));
            $this->fail('Reactivated over the limit');
        } catch (QuotaExceeded) {
            $this->assertSame(QrCodeStatus::Inactive, $this->inTenant($r->tenant, fn () => $first->fresh()->status));
        }
        $this->inTenant($r->tenant, fn () => app(QRCodeService::class)->deactivate($spare, $r->owner));
        $this->inTenant($r->tenant, fn () => app(QRCodeService::class)->activate($first, $r->owner));
        $this->assertSame(QrCodeStatus::Active, $this->inTenant($r->tenant, fn () => $first->fresh()->status));

        // Over HTTP the limit is a friendly message.
        $this->actingAs($r->owner)->post($this->tenantUrl($r->tenant, 'qr-codes/tables'), ['branch' => $r->branch->public_id])->assertSessionHas('error');
        $this->setQrLimit($r, null);
        $this->actingAs($r->owner)->post($this->tenantUrl($r->tenant, 'qr-codes/tables'), ['branch' => $r->branch->public_id])->assertSessionHas('status');
        $this->assertSame(4, $this->inTenant($r->tenant, fn () => QrCode::query()->whereNotNull('table_id')->where('status', 'active')->count()));
    }

    public function test_branch_scope_permissions_and_isolation(): void
    {
        $live = $this->livePortal('qr-scope');
        $r = $live['r'];
        $harbour = $this->addBranch($r->tenant, 'Harbour');
        $harbourTable = $this->inTenant($r->tenant, fn () => app(TableService::class)->create($harbour, ['table_number' => 'H1'], $r->owner));
        $mainCode = $this->tableCode($live);
        $harbourCode = $this->qr($r, ['type' => 'table', 'branch' => $harbour->public_id, 'table' => $harbourTable->public_id]);
        $wholeCode = $this->qr($r, ['type' => 'restaurant']);

        $marketer = $this->addMember($r->tenant, 'marketing_manager');
        $this->limitToBranches($marketer, [$harbour]);
        $this->actingAs($marketer->user);

        $this->get($this->tenantUrl($r->tenant, 'qr-codes'))->assertOk()
            ->assertSee($harbourCode->name)->assertDontSee($mainCode->name)->assertDontSee('Restaurant menu');
        $this->get($this->tenantUrl($r->tenant, 'qr-codes/'.$harbourCode->public_id.'/download?format=svg'))->assertOk();
        $this->get($this->tenantUrl($r->tenant, 'qr-codes/'.$mainCode->public_id.'/download?format=svg'))->assertForbidden();
        $this->get($this->tenantUrl($r->tenant, 'qr-codes/'.$wholeCode->public_id.'/edit'))->assertForbidden();
        $this->patch($this->tenantUrl($r->tenant, 'qr-codes/'.$mainCode->public_id.'/status'), ['active' => 0])->assertForbidden();
        $this->get($this->tenantUrl($r->tenant, 'branches/'.$r->branch->public_id.'/qr-sheet'))->assertForbidden();
        $this->get($this->tenantUrl($r->tenant, 'branches/'.$harbour->public_id.'/qr-sheet'))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        app(TenantContext::class)->set($r->tenant, $marketer);
        Livewire::actingAs($marketer->user)->test(QRCodeGenerator::class)
            ->set('type', 'restaurant')->call('save')->assertForbidden();

        // No QR permission at all; another restaurant's code is not found.
        $this->actingAs($this->addMember($r->tenant, 'waiter')->user)->get($this->tenantUrl($r->tenant, 'qr-codes'))->assertForbidden();
        $other = $this->livePortal('qr-scope-other');
        $foreign = $this->tableCode($other);
        $this->actingAs($r->owner)->get($this->tenantUrl($r->tenant, 'qr-codes/'.$foreign->public_id.'/download'))->assertNotFound();
        $this->actingAs($r->owner)->patch($this->tenantUrl($r->tenant, 'qr-codes/'.$foreign->public_id.'/status'), ['active' => 0])->assertNotFound();
    }

    public function test_tables_and_branches_with_codes_cannot_be_deleted(): void
    {
        $live = $this->livePortal('qr-delete');
        $r = $live['r'];
        $harbour = $this->addBranch($r->tenant, 'Harbour');
        $this->tableCode($live);
        $this->qr($r, ['type' => 'branch', 'branch' => $harbour->public_id]);

        try {
            $this->inTenant($r->tenant, fn () => app(TableService::class)->delete($live['table'], $r->owner));
            $this->fail('Deleted a table with a QR code');
        } catch (RestaurantRuleViolation) {
            $this->assertTrue($this->inTenant($r->tenant, fn () => RestaurantTable::query()->whereKey($live['table']->id)->exists()));
        }

        $this->expectException(BranchProtected::class);
        $this->inTenant($r->tenant, fn () => app(BranchService::class)->delete($harbour, $r->owner));
    }

    public function test_deactivate_and_reactivate_over_http_are_audited(): void
    {
        $live = $this->livePortal('qr-status');
        $r = $live['r'];
        $code = $this->tableCode($live);
        $this->actingAs($r->owner);

        $this->patch($this->tenantUrl($r->tenant, 'qr-codes/'.$code->public_id.'/status'), ['active' => 0])->assertSessionHas('status');
        $this->assertSame(QrCodeStatus::Inactive, $this->inTenant($r->tenant, fn () => $code->fresh()->status));
        $this->patch($this->tenantUrl($r->tenant, 'qr-codes/'.$code->public_id.'/status'), ['active' => 1])->assertSessionHas('status');
        $this->assertSame(QrCodeStatus::Active, $this->inTenant($r->tenant, fn () => $code->fresh()->status));
        $this->assertSame(['qr.activated', 'qr.created', 'qr.deactivated'], ActivityLog::query()->where('tenant_id', $r->tenant->id)
            ->where('action', 'like', 'qr.%')->orderBy('action')->pluck('action')->all());

        // An inactive table blocks reactivation.
        $this->patch($this->tenantUrl($r->tenant, 'qr-codes/'.$code->public_id.'/status'), ['active' => 0]);
        $this->inTenant($r->tenant, fn () => app(TableService::class)->setStatus($live['table'], TableStatus::Inactive, $r->owner));
        $this->patch($this->tenantUrl($r->tenant, 'qr-codes/'.$code->public_id.'/status'), ['active' => 1])->assertSessionHas('error');
    }

    public function test_index_and_forms_render_with_escaped_names(): void
    {
        $live = $this->livePortal('qr-render');
        $r = $live['r'];
        $code = $this->qr($r, ['type' => 'restaurant', 'name' => '<script>alert(1)</script>', 'design' => ['label' => '<b>x</b>']]);
        $this->actingAs($r->owner);

        $this->get($this->tenantUrl($r->tenant, 'qr-codes'))->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)', false)
            ->assertSee(__('Codes for every table'));
        $this->get($this->tenantUrl($r->tenant, 'qr-codes/create'))->assertOk()->assertSee(__('What should the code open?'));
        $this->get($this->tenantUrl($r->tenant, 'qr-codes/'.$code->public_id.'/edit'))->assertOk()->assertDontSee('<b>x</b>', false);
        $svg = $this->get($this->tenantUrl($r->tenant, 'qr-codes/'.$code->public_id.'/download?format=svg'))->assertOk()->getContent();
        $this->assertStringNotContainsString('<b>x</b>', (string) $svg);
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', (string) $svg);
        $this->get($this->tenantUrl($r->tenant, 'qr-codes/'.$code->public_id.'/download?format=gif'))->assertNotFound();
        $this->get($this->tenantUrl($r->tenant, 'qr-codes/'.$code->public_id.'/download?format=png&size=99'))->assertNotFound();
    }
}
