<?php

namespace Tests\Feature\Tenancy;

use App\DTOs\Tenancy\TenantRegistrationData;
use App\Enums\Tenancy\RegistrationSource;
use App\Events\Tenancy\TenantRegistered;
use App\Exceptions\Tenancy\SlugUnavailable;
use App\Models\Access\Role;
use App\Models\Menu\Menu;
use App\Models\Tenancy\Branch;
use App\Models\User;
use App\Services\Tenancy\TenantRegistrationService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** "Rollback on partial onboarding" acceptance criterion, on MySQL/MariaDB. */
class OnboardingAtomicityTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<int> */
    private array $registeredEvents = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessCatalog();
        Event::listen(TenantRegistered::class, fn (TenantRegistered $e) => $this->registeredEvents[] = $e->tenantId);
    }

    private function data(array $overrides = []): TenantRegistrationData
    {
        return TenantRegistrationData::fromInput(array_merge([
            'restaurant_name' => 'Atomic Grill',
            'slug' => 'atomic-grill',
            'business_type' => 'restaurant',
            'locale' => 'en',
            'owner_name' => 'New Owner',
            'owner_email' => 'new-owner@example.com',
            'password' => 'Restaurant2026',
        ], $overrides), RegistrationSource::SelfService);
    }

    private function assertNothingPersisted(): void
    {
        foreach (['tenants', 'tenant_settings', 'tenant_memberships', 'membership_roles', 'branches', 'menus', 'activity_logs', 'users'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), "{$table} should be empty after rollback");
        }
        $this->assertSame([], $this->registeredEvents, 'TenantRegistered must not be dispatched for a rolled-back registration');
        $this->assertFalse(app(TenantContext::class)->has(), 'Tenant context must be restored after a failure');
    }

    /** @return array<string, array{0: class-string}> */
    public static function failingSteps(): array
    {
        return [
            'draft menu' => [Menu::class],
            'primary branch' => [Branch::class],
        ];
    }

    #[DataProvider('failingSteps')]
    public function test_failure_at_any_step_rolls_back_everything_including_the_new_owner(string $model): void
    {
        $model::creating(fn () => throw new RuntimeException('simulated failure'));

        try {
            app(TenantRegistrationService::class)->register($this->data());
            $this->fail('Registration should have failed');
        } catch (RuntimeException $e) {
            $this->assertSame('simulated failure', $e->getMessage());
        }

        $this->assertNothingPersisted();
    }

    public function test_missing_access_catalogue_fails_closed_and_rolls_back(): void
    {
        DB::table('role_permissions')->delete();
        Role::query()->delete();

        $this->expectException(RuntimeException::class);

        try {
            app(TenantRegistrationService::class)->register($this->data());
        } finally {
            $this->assertNothingPersisted();
        }
    }

    public function test_slug_race_loser_gets_slug_unavailable_and_nothing_is_kept(): void
    {
        // Simulates a concurrent registration that inserted the slug after validation passed:
        // the unique index decides, and the losing transaction is rolled back entirely.
        $this->registerTenant(['slug' => 'atomic-grill']);
        $this->registeredEvents = [];
        $before = ['tenants' => DB::table('tenants')->count(), 'users' => DB::table('users')->count(), 'branches' => DB::table('branches')->count()];

        try {
            app(TenantRegistrationService::class)->register($this->data());
            $this->fail('Expected SlugUnavailable');
        } catch (SlugUnavailable $e) {
            $this->assertSame('atomic-grill', $e->slug);
        }

        $this->assertSame($before, ['tenants' => DB::table('tenants')->count(), 'users' => DB::table('users')->count(), 'branches' => DB::table('branches')->count()]);
        $this->assertDatabaseMissing('users', ['email' => 'new-owner@example.com']);
        $this->assertSame([], $this->registeredEvents);
    }

    public function test_service_rejects_reserved_and_malformed_slugs_even_without_form_validation(): void
    {
        foreach (['platform', 'app', 'Bad Slug', 'a', '-x-'] as $slug) {
            try {
                app(TenantRegistrationService::class)->register($this->data(['slug' => $slug]));
                $this->fail("Slug {$slug} should be rejected");
            } catch (SlugUnavailable) {
                $this->assertDatabaseCount('tenants', 0);
            }
        }
    }

    public function test_event_is_dispatched_only_after_the_outer_transaction_commits(): void
    {
        DB::beginTransaction();
        $result = app(TenantRegistrationService::class)->register($this->data());
        $this->assertSame([], $this->registeredEvents, 'not yet committed');
        DB::rollBack();

        $this->assertSame([], $this->registeredEvents);
        $this->assertDatabaseMissing('tenants', ['id' => $result->tenant->id]);

        app(TenantRegistrationService::class)->register($this->data());
        $this->assertCount(1, $this->registeredEvents);
    }

    public function test_existing_owner_is_reused_and_kept_on_failure(): void
    {
        $owner = User::factory()->create();
        Menu::creating(fn () => throw new RuntimeException('fail'));

        try {
            app(TenantRegistrationService::class)->register(TenantRegistrationData::fromInput([
                'restaurant_name' => 'X', 'slug' => 'existing-owner', 'locale' => 'en',
            ], RegistrationSource::Platform, $owner));
        } catch (RuntimeException) {
        }

        $this->assertModelExists($owner);
        $this->assertDatabaseCount('tenants', 0);
        $this->assertDatabaseCount('tenant_memberships', 0);
    }
}
