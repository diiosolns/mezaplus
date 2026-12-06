<?php

namespace Tests\Feature\Platform;

use App\Enums\Tenancy\TenantStatus;
use App\Livewire\Platform\TenantTable;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** SRS §09.1 platform tenants CRUD/status and §10.3 TenantTable. */
class TenantManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->platformOwner();
    }

    public function test_index_lists_restaurants_with_their_owners(): void
    {
        $r = $this->registerTenant(['restaurant_name' => 'Alpha Bistro', 'slug' => 'alpha']);

        $this->actingAs($this->owner)->get('/platform/tenants')
            ->assertOk()
            ->assertSee('Alpha Bistro')
            ->assertSee($r->owner->email)
            ->assertSee(route('platform.tenants.show', ['tenant' => $r->tenant->public_id]), false)
            ->assertSee(route('platform.tenants.create'), false);
    }

    public function test_tenant_table_searches_filters_and_paginates(): void
    {
        $alpha = $this->registerTenant(['restaurant_name' => 'Alpha Bistro', 'slug' => 'alpha']);
        $this->registerTenant(['restaurant_name' => 'Beta Grill', 'slug' => 'beta'], status: TenantStatus::Pending);

        Livewire::actingAs($this->owner)->test(TenantTable::class)
            ->assertSee('Alpha Bistro')->assertSee('Beta Grill')
            ->set('search', 'alp')->assertSee('Alpha Bistro')->assertDontSee('Beta Grill')
            ->set('search', $alpha->owner->email)->assertSee('Alpha Bistro')->assertDontSee('Beta Grill')
            ->set('search', '%')->assertSee('No restaurants found.')
            ->set('search', '')
            ->set('status', 'pending')->assertSee('Beta Grill')->assertDontSee('Alpha Bistro');

        for ($i = 0; $i < 16; $i++) {
            $this->registerTenant(['slug' => 'bulk-'.$i]);
        }

        Livewire::actingAs($this->owner)->test(TenantTable::class)->assertSee('pagination', false);
    }

    public function test_tenant_table_is_forbidden_for_non_platform_users(): void
    {
        $r = $this->registerTenant(['slug' => 'alpha']);

        Livewire::actingAs($r->owner)->test(TenantTable::class)->assertForbidden();
    }

    public function test_platform_creates_restaurant_for_existing_user(): void
    {
        $existing = User::factory()->create(['email' => 'chef@example.com']);

        $response = $this->actingAs($this->owner)->post('/platform/tenants', [
            'restaurant_name' => 'Chef Place',
            'slug' => 'chef-place',
            'business_type' => 'cafe',
            'locale' => 'sw',
            'owner_email' => 'CHEF@example.com',
        ]);

        $tenant = Tenant::query()->where('slug', 'chef-place')->sole();
        $response->assertRedirect(route('platform.tenants.show', ['tenant' => $tenant->public_id]));
        $this->assertSame(TenantStatus::Active, $tenant->status);
        $this->assertNotNull($tenant->approved_at);
        $this->assertSame($existing->id, $tenant->owners()->sole()->user_id);
        $this->assertSame('Tawi Kuu', $tenant->branches()->sole()->name);
        $this->assertDatabaseHas('activity_logs', ['tenant_id' => $tenant->id, 'action' => 'tenant.registered', 'actor_id' => $this->owner->id]);
        $this->assertSame('platform', $tenant->settings()->where('setting_key', 'onboarding.source')->value('setting_value'));
    }

    public function test_platform_creates_restaurant_and_account_for_new_owner(): void
    {
        Notification::fake();

        $this->actingAs($this->owner)->post('/platform/tenants', [
            'restaurant_name' => 'New Place', 'slug' => 'new-place', 'business_type' => 'restaurant',
            'locale' => 'en', 'owner_email' => 'newowner@example.com', 'owner_name' => 'New Owner',
        ])->assertSessionHas('status', 'Restaurant created. The owner has been sent a link to set their password.');

        $newOwner = User::query()->where('email', 'newowner@example.com')->sole();
        $this->assertFalse($newOwner->hasVerifiedEmail());
        Notification::assertSentTo($newOwner, ResetPassword::class);
        $this->assertAuthenticatedAs($this->owner); // the platform user stays signed in as themselves
    }

    public function test_new_owner_requires_a_name_and_slug_rules_apply(): void
    {
        $this->actingAs($this->owner)->post('/platform/tenants', [
            'restaurant_name' => 'X Place', 'slug' => 'platform', 'business_type' => 'restaurant',
            'locale' => 'en', 'owner_email' => 'nobody@example.com',
        ])->assertSessionHasErrors(['slug', 'owner_name']);

        $this->assertDatabaseCount('tenants', 0);
    }

    public function test_support_role_cannot_create_or_change_status(): void
    {
        $support = $this->platformOwner(role: 'support');
        $r = $this->registerTenant(['slug' => 'alpha'], status: TenantStatus::Pending);

        $this->actingAs($support)->get('/platform/tenants/'.$r->tenant->public_id)->assertOk()->assertDontSee('Change status');
        $this->actingAs($support)->post('/platform/tenants', ['restaurant_name' => 'Y', 'slug' => 'yyy', 'business_type' => 'bar', 'locale' => 'en', 'owner_email' => 'y@example.com', 'owner_name' => 'Y'])->assertForbidden();
        $this->actingAs($support)->patch('/platform/tenants/'.$r->tenant->public_id.'/status', ['status' => 'active'])->assertForbidden();

        $this->assertSame(TenantStatus::Pending, $r->tenant->fresh()->status);
    }

    public function test_show_page_displays_details_owners_and_actions(): void
    {
        $r = $this->registerTenant(['restaurant_name' => 'Alpha Bistro', 'slug' => 'alpha'], status: TenantStatus::Pending);

        $this->actingAs($this->owner)->get('/platform/tenants/'.$r->tenant->public_id)
            ->assertOk()
            ->assertSee('Alpha Bistro')
            ->assertSee($r->owner->email)
            ->assertSee('Approve and activate')
            ->assertSee('name="status" value="archived"', false)
            ->assertDontSee('name="status" value="suspended"', false)
            ->assertSee('tenant.registered');

        $this->actingAs($this->owner)->get('/platform/tenants/'.$r->tenant->slug)->assertNotFound();
        $this->actingAs($this->owner)->get('/platform/tenants/'.$r->tenant->id)->assertNotFound();
    }

    public function test_full_lifecycle_approve_suspend_reactivate_archive(): void
    {
        $r = $this->registerTenant(['slug' => 'alpha'], status: TenantStatus::Pending);
        $url = '/platform/tenants/'.$r->tenant->public_id.'/status';

        $this->actingAs($this->owner)->patch($url, ['status' => 'active'])->assertSessionHasNoErrors();
        $tenant = $r->tenant->fresh();
        $this->assertSame(TenantStatus::Active, $tenant->status);
        $this->assertNotNull($tenant->approved_at);
        $this->assertNotNull($tenant->activated_at);

        $this->actingAs($this->owner)->patch($url, ['status' => 'suspended'])->assertSessionHasErrors('reason');
        $this->assertSame(TenantStatus::Active, $tenant->fresh()->status);

        $this->actingAs($this->owner)->patch($url, ['status' => 'suspended', 'reason' => 'Unpaid invoice'])->assertSessionHasNoErrors();
        $this->assertSame(TenantStatus::Suspended, $tenant->fresh()->status);
        $this->assertNotNull($tenant->fresh()->suspended_at);
        $this->actingAs($r->owner)->get('/app/alpha/dashboard')->assertForbidden();

        $this->actingAs($this->owner)->patch($url, ['status' => 'active']);
        $this->assertSame(TenantStatus::Active, $tenant->fresh()->status);
        $this->assertNull($tenant->fresh()->suspended_at);
        $this->actingAs($r->owner)->get('/app/alpha/dashboard')->assertOk();

        $this->actingAs($this->owner)->patch($url, ['status' => 'archived', 'reason' => 'Closed down']);
        $this->assertSame(TenantStatus::Archived, $tenant->fresh()->status);

        // Archived is final.
        $this->actingAs($this->owner)->from('/platform/tenants/'.$r->tenant->public_id)->patch($url, ['status' => 'active'])
            ->assertSessionHasErrors('status');
        $this->assertSame(TenantStatus::Archived, $tenant->fresh()->status);

        $actions = \DB::table('activity_logs')->where('tenant_id', $tenant->id)->where('action', 'tenant.status_changed')
            ->orderBy('id')->pluck('metadata')->map(fn ($m) => json_decode($m, true))->all();
        // assertEquals: MySQL's JSON type normalises key order (MariaDB keeps insertion order).
        $this->assertEquals([
            ['from' => 'pending', 'to' => 'active'],
            ['from' => 'active', 'to' => 'suspended', 'reason' => 'Unpaid invoice'],
            ['from' => 'suspended', 'to' => 'active'],
            ['from' => 'active', 'to' => 'archived', 'reason' => 'Closed down'],
        ], $actions);
    }

    public function test_status_endpoint_rejects_invalid_values_and_methods(): void
    {
        $r = $this->registerTenant(['slug' => 'alpha'], status: TenantStatus::Pending);
        $url = '/platform/tenants/'.$r->tenant->public_id.'/status';

        $this->actingAs($this->owner)->patch($url, ['status' => 'pending'])->assertSessionHasErrors('status');
        $this->actingAs($this->owner)->patch($url, ['status' => 'deleted'])->assertSessionHasErrors('status');
        $this->actingAs($this->owner)->patch($url, ['status' => 'suspended', 'reason' => 'x'])->assertSessionHasErrors('status');
        $this->assertContains($this->actingAs($this->owner)->get($url)->status(), [404, 405]);

        $this->assertSame(TenantStatus::Pending, $r->tenant->fresh()->status);
    }
}
