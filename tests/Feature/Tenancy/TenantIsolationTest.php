<?php

namespace Tests\Feature\Tenancy;

use App\DTOs\Tenancy\TenantRegistrationResult;
use App\Exceptions\Tenancy\MissingTenantContext;
use App\Exceptions\Tenancy\TenantMismatch;
use App\Http\Middleware\EnsureTenantActive;
use App\Models\Menu\Menu;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Models\Tenancy\TenantMembership;
use App\Models\Tenancy\TenantSetting;
use App\Services\Tenancy\TenantSettingsService;
use App\Support\Tenancy\TenantCache;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Two-tenant isolation across ids, slugs, relationships, route binding, cache and
 * settings (SRS §02 data boundary, §12 tenant leakage). Livewire and job isolation are
 * covered in TenantLivewireTest and TenantJobContextTest.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private TenantRegistrationResult $a;

    private TenantRegistrationResult $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->registerTenant(['restaurant_name' => 'Alpha Bistro', 'slug' => 'alpha']);
        $this->b = $this->registerTenant(['restaurant_name' => 'Beta Grill', 'slug' => 'beta']);
    }

    public function test_queries_are_scoped_to_the_tenant_in_context(): void
    {
        $this->inTenant($this->a->tenant, function () {
            $this->assertSame([$this->a->branch->id], Branch::query()->pluck('id')->all());
            $this->assertSame([$this->a->menu->id], Menu::query()->pluck('id')->all());
            $this->assertNull(Branch::query()->find($this->b->branch->id));
            $this->assertNull(Menu::query()->where('public_id', $this->b->menu->public_id)->first());
            $this->assertSame(0, TenantSetting::query()->where('tenant_id', $this->b->tenant->id)->count());
            $this->assertSame(1, TenantMembership::query()->count());
        });

        $this->inTenant($this->b->tenant, fn () => $this->assertSame([$this->b->branch->id], Branch::query()->pluck('id')->all()));
    }

    public function test_queries_without_tenant_context_fail_closed(): void
    {
        $this->assertFalse(app(TenantContext::class)->has());
        $this->assertSame(0, Branch::query()->count());
        $this->assertSame(0, Menu::query()->count());
        $this->assertNull(Branch::query()->find($this->a->branch->id));

        // The explicit, named bypass sees everything (platform-wide reads only).
        $this->assertSame(2, Branch::acrossTenants()->count());
    }

    public function test_writes_require_and_match_the_tenant_context(): void
    {
        try {
            Branch::query()->create(['name' => 'Orphan', 'slug' => 'orphan']);
            $this->fail('Creating without tenant context must fail');
        } catch (MissingTenantContext) {
        }

        $this->inTenant($this->a->tenant, function () {
            $branch = Branch::query()->create(['name' => 'Second', 'slug' => 'second']);
            $this->assertSame($this->a->tenant->id, $branch->tenant_id);

            $this->expectException(TenantMismatch::class);
            $foreign = new Branch(['name' => 'Smuggled', 'slug' => 'smuggled']);
            $foreign->tenant_id = $this->b->tenant->id;
            $foreign->save();
        });
    }

    public function test_tenant_id_is_immutable(): void
    {
        $this->expectException(TenantMismatch::class);

        $this->inTenant($this->a->tenant, function () {
            $branch = Branch::query()->sole();
            $branch->tenant_id = $this->b->tenant->id;
            $branch->save();
        });
    }

    public function test_relationships_only_reach_their_own_tenant(): void
    {
        $this->assertSame([$this->a->branch->id], $this->a->tenant->branches()->pluck('id')->all());
        $this->assertSame([$this->b->menu->id], $this->b->tenant->menus()->pluck('id')->all());
        $this->assertSame([$this->a->owner->id], $this->a->tenant->owners()->pluck('user_id')->all());

        // Even inside tenant A's context, tenant B's relation does not leak A's rows.
        $this->inTenant($this->a->tenant, fn () => $this->assertSame([$this->b->branch->id], $this->b->tenant->branches()->pluck('id')->all()));
    }

    public function test_composite_foreign_key_blocks_cross_tenant_role_assignment(): void
    {
        $this->expectException(QueryException::class);

        // membership of tenant B recorded under tenant A: rejected by the database itself.
        DB::table('membership_roles')->insert([
            'tenant_id' => $this->a->tenant->id,
            'membership_id' => $this->b->membership->id,
            'role_id' => DB::table('roles')->where('code', 'waiter')->where('scope', 'tenant')->value('id'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_only_one_primary_branch_per_tenant(): void
    {
        $this->expectException(QueryException::class);

        $this->inTenant($this->a->tenant, function () {
            $branch = new Branch(['name' => 'Another', 'slug' => 'another']);
            $branch->forceFill(['is_primary' => true])->save();
        });
    }

    public function test_same_branch_slug_is_allowed_in_different_tenants_but_not_twice_in_one(): void
    {
        // Both tenants already have a "main" branch from onboarding.
        $this->assertSame(2, Branch::acrossTenants()->where('slug', 'main')->count());

        $this->expectException(QueryException::class);
        $this->inTenant($this->a->tenant, fn () => Branch::query()->create(['name' => 'Dup', 'slug' => 'main']));
    }

    public function test_child_route_binding_is_resolved_inside_the_tenant(): void
    {
        Route::middleware(['web', 'auth', 'active', 'verified', 'tenant.resolve', 'tenant.membership', EnsureTenantActive::class])
            ->get('/app/{tenant}/test-branches/{branch}', fn (Tenant $tenant, Branch $branch) => $branch->name.'@'.$tenant->slug);

        $this->actingAs($this->a->owner)->get('/app/alpha/test-branches/'.$this->a->branch->public_id)
            ->assertOk()->assertSee('Main Branch@alpha');

        // Tenant B's branch id under tenant A's URL: 404, never B's data.
        $this->actingAs($this->a->owner)->get('/app/alpha/test-branches/'.$this->b->branch->public_id)->assertNotFound();
        // Tenant B's URL for A's owner: not a member → 404.
        $this->actingAs($this->a->owner)->get('/app/beta/test-branches/'.$this->b->branch->public_id)->assertNotFound();
    }

    public function test_workspace_pages_never_show_another_tenants_data(): void
    {
        $this->actingAs($this->a->owner)->get('/app/alpha/dashboard')
            ->assertOk()->assertSee('Alpha Bistro')->assertDontSee('Beta Grill');

        $this->actingAs($this->a->owner)->get('/app/beta/dashboard')->assertNotFound();
        $this->actingAs($this->a->owner)->get('/app/BETA/dashboard')->assertNotFound();
        $this->actingAs($this->a->owner)->get('/app/'.$this->b->tenant->id.'/dashboard')->assertNotFound();
        $this->actingAs($this->a->owner)->get('/app/'.$this->b->tenant->public_id.'/dashboard')->assertNotFound();
    }

    public function test_tenant_cache_keys_are_isolated_and_require_context(): void
    {
        $cache = app(TenantCache::class);

        $this->inTenant($this->a->tenant, fn () => $cache->put('greeting', 'alpha'));
        $this->inTenant($this->b->tenant, fn () => $cache->put('greeting', 'beta'));

        $this->assertSame('alpha', $this->inTenant($this->a->tenant, fn () => $cache->get('greeting')));
        $this->assertSame('beta', $this->inTenant($this->b->tenant, fn () => $cache->get('greeting')));
        $this->assertSame('tenant:'.$this->a->tenant->id.':greeting', $this->inTenant($this->a->tenant, fn () => $cache->key('greeting')));

        $this->expectException(MissingTenantContext::class);
        $cache->get('greeting');
    }

    public function test_tenant_settings_are_isolated_and_cache_is_invalidated(): void
    {
        $settings = app(TenantSettingsService::class);

        $this->inTenant($this->a->tenant, fn () => $settings->set('theme.colour', 'green'));

        $this->assertSame('green', $this->inTenant($this->a->tenant, fn () => $settings->get('theme.colour')));
        $this->assertNull($this->inTenant($this->b->tenant, fn () => $settings->get('theme.colour')));

        $this->inTenant($this->a->tenant, fn () => $settings->set('theme.colour', 'blue'));
        $this->assertSame('blue', $this->inTenant($this->a->tenant, fn () => $settings->get('theme.colour')));
    }

    public function test_context_run_restores_previous_context_even_on_exception(): void
    {
        $context = app(TenantContext::class);
        $context->set($this->a->tenant);

        try {
            $context->run($this->b->tenant, fn () => throw new \RuntimeException('boom'));
        } catch (\RuntimeException) {
        }

        $this->assertSame($this->a->tenant->id, $context->id());
    }

    public function test_each_request_starts_without_tenant_context(): void
    {
        app(TenantContext::class)->set($this->b->tenant);

        // Even with stale context in the container, an unrelated request clears it.
        $this->actingAs($this->a->owner)->get('/account')->assertOk()->assertDontSee('Beta Grill');
        $this->assertFalse(app(TenantContext::class)->has());
    }
}
