<?php

namespace Tests\Feature\Tenancy;

use App\DTOs\Tenancy\TenantRegistrationResult;
use App\Enums\Tenancy\TenantStatus;
use App\Http\Middleware\EnsureTenantActive;
use App\Http\Middleware\EnsureTenantMembership;
use App\Http\Middleware\ResolveTenant;
use App\Livewire\Tenant\SetupChecklist;
use App\Services\Tenancy\TenantSettingsService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** Livewire hydration keeps its tenant: SRS §02 "Livewire actions" isolation. */
class TenantLivewireTest extends TestCase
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

    private function mountFor(TenantRegistrationResult $r): Testable
    {
        app(TenantContext::class)->set($r->tenant, $r->membership);

        return Livewire::actingAs($r->owner)->test(SetupChecklist::class);
    }

    private function dismissedFor(TenantRegistrationResult $r): bool
    {
        return (bool) $this->inTenant($r->tenant, fn () => app(TenantSettingsService::class)->get('onboarding.checklist_dismissed'));
    }

    public function test_component_renders_its_own_tenant_and_actions_write_only_there(): void
    {
        $component = $this->mountFor($this->a)
            ->assertSee('Main Branch')
            ->assertSet('tenantPublicId', $this->a->tenant->public_id);

        $component->call('dismiss')->assertOk();

        $this->assertTrue($this->dismissedFor($this->a));
        $this->assertFalse($this->dismissedFor($this->b));
    }

    public function test_component_rehydrates_context_from_its_locked_tenant(): void
    {
        $component = $this->mountFor($this->a);

        // A fresh request (e.g. /livewire/update) arrives without any tenant context.
        app(TenantContext::class)->clear();
        $component->call('dismiss')->assertOk();

        $this->assertTrue($this->dismissedFor($this->a));
    }

    public function test_request_under_another_tenants_context_is_refused(): void
    {
        $component = $this->mountFor($this->a);

        app(TenantContext::class)->set($this->b->tenant, $this->b->membership);
        $component->call('dismiss')->assertForbidden();

        $this->assertFalse($this->dismissedFor($this->a));
        $this->assertFalse($this->dismissedFor($this->b));
    }

    public function test_locked_tenant_cannot_be_changed_from_the_browser(): void
    {
        $component = $this->mountFor($this->a);

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $component->set('tenantPublicId', $this->b->tenant->public_id);
    }

    public function test_user_who_is_not_a_member_cannot_mount(): void
    {
        app(TenantContext::class)->set($this->a->tenant);

        Livewire::actingAs($this->b->owner)->test(SetupChecklist::class)->assertForbidden();
    }

    public function test_suspension_mid_session_blocks_actions(): void
    {
        $component = $this->mountFor($this->a);
        app(TenantContext::class)->clear();

        $this->a->tenant->forceFill(['status' => TenantStatus::Suspended])->save();
        $component->call('dismiss')->assertForbidden();

        $this->assertFalse($this->dismissedFor($this->a));
    }

    public function test_membership_loss_mid_session_blocks_actions(): void
    {
        $component = $this->mountFor($this->a);
        app(TenantContext::class)->clear();

        $this->a->membership->forceFill(['status' => 'inactive'])->save();
        $component->call('dismiss')->assertForbidden();

        $this->assertFalse($this->dismissedFor($this->a));
    }

    public function test_member_without_permission_cannot_call_actions(): void
    {
        $waiter = $this->addMember($this->a->tenant, 'waiter');
        app(TenantContext::class)->set($this->a->tenant, $waiter);

        Livewire::actingAs($waiter->user)->test(SetupChecklist::class)
            ->assertDontSee('Hide checklist')
            ->call('dismiss')->assertForbidden();
    }

    public function test_livewire_persistent_middleware_includes_tenant_middleware(): void
    {
        $persistent = Livewire::getPersistentMiddleware();

        foreach ([ResolveTenant::class, EnsureTenantMembership::class, EnsureTenantActive::class] as $middleware) {
            $this->assertContains($middleware, $persistent);
        }
    }
}
