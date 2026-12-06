<?php

namespace Tests\Feature\Tenancy;

use App\Enums\Tenancy\TenantStatus;
use App\Models\Audit\ActivityLog;
use App\Models\Menu\Menu;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Models\Tenancy\TenantMembership;
use App\Models\User;
use App\Notifications\Platform\TenantRegistrationReceived;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** SRS §03 self-service onboarding over HTTP. */
class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessCatalog();
        RateLimiter::clear('registration');
    }

    /** @return array<string, mixed> */
    private function guestPayload(array $overrides = []): array
    {
        return array_merge([
            'owner_name' => 'Asha Mushi',
            'owner_email' => 'Asha@Example.com',
            'owner_phone' => '+255 712 345 678',
            'password' => 'Restaurant2026',
            'password_confirmation' => 'Restaurant2026',
            'restaurant_name' => 'Mama Asha Kitchen',
            'slug' => 'mama-asha',
            'business_type' => 'restaurant',
            'accept_terms' => '1',
        ], $overrides);
    }

    public function test_registration_page_renders_for_guests_and_users(): void
    {
        $this->get('/register')->assertOk()->assertSee('Register your restaurant')->assertSee('name="owner_email"', false);

        $user = User::factory()->create();
        $this->actingAs($user)->get('/register')->assertOk()->assertDontSee('name="owner_email"', false)
            ->assertSee($user->email);
    }

    public function test_guest_registration_creates_everything_atomically_and_awaits_approval(): void
    {
        Notification::fake();

        $response = $this->post('/register', $this->guestPayload());

        $response->assertRedirect(route('verification.notice'));
        $owner = User::query()->where('email', 'asha@example.com')->sole();
        $this->assertAuthenticatedAs($owner);
        $this->assertFalse($owner->hasVerifiedEmail());
        $this->assertSame('+255712345678', $owner->phone);

        $tenant = Tenant::query()->where('slug', 'mama-asha')->sole();
        $this->assertSame(TenantStatus::Pending, $tenant->status);
        $this->assertSame('Mama Asha Kitchen', $tenant->name);
        $this->assertSame('TZS', $tenant->currency);
        $this->assertSame('Africa/Dar_es_Salaam', $tenant->timezone);
        $this->assertNull($tenant->activated_at);

        $membership = $tenant->memberships()->sole();
        $this->assertTrue($membership->is_owner);
        $this->assertSame($owner->id, $membership->user_id);
        $this->assertSame(['owner'], $membership->roles()->pluck('code')->all());

        $branch = $tenant->branches()->sole();
        $this->assertTrue($branch->is_primary);
        $this->assertSame('Main Branch', $branch->name);

        $menu = $tenant->menus()->sole();
        $this->assertSame('draft', $menu->status->value);
        $this->assertSame('Main Menu', $menu->name);
        $this->assertNull($menu->published_at);

        $this->assertSame('trial', $tenant->settings()->where('setting_key', 'onboarding.plan_intent')->value('setting_value'));
        $this->assertDatabaseHas('activity_logs', [
            'tenant_id' => $tenant->id, 'action' => 'tenant.registered', 'actor_id' => $owner->id, 'subject_type' => 'tenants',
        ]);
        $this->assertStringNotContainsString('Restaurant2026', (string) json_encode(ActivityLog::query()->get()->toArray()));

        Notification::assertSentTo($owner, VerifyEmail::class);
        Notification::assertSentOnDemand(TenantRegistrationReceived::class, function ($notification, $channels, AnonymousNotifiable $notifiable) use ($tenant) {
            return $notification->tenant->is($tenant) && $notifiable->routes['mail'] === 'support@mezaplus.nizybit.pw';
        });
    }

    public function test_swahili_registration_uses_swahili_defaults(): void
    {
        $this->withSession(['locale' => 'sw'])->post('/register', $this->guestPayload(['slug' => 'mgahawa-wa-asha']));

        $tenant = Tenant::query()->where('slug', 'mgahawa-wa-asha')->sole();
        $this->assertSame('sw', $tenant->locale);
        $this->assertSame('Tawi Kuu', $tenant->branches()->sole()->name);
        $this->assertSame('Menyu Kuu', $tenant->menus()->sole()->name);
    }

    public function test_tenants_are_active_immediately_when_approval_is_not_required(): void
    {
        config(['tenancy.registration.requires_approval' => false]);

        $this->post('/register', $this->guestPayload());

        $tenant = Tenant::query()->where('slug', 'mama-asha')->sole();
        $this->assertSame(TenantStatus::Active, $tenant->status);
        $this->assertNotNull($tenant->activated_at);
    }

    public function test_signed_in_user_adds_another_restaurant_to_their_account(): void
    {
        $user = User::factory()->create();
        $this->registerTenant(['slug' => 'first-place'], $user);

        $this->actingAs($user)->post('/register', [
            'restaurant_name' => 'Second Place',
            'slug' => 'second-place',
            'business_type' => 'cafe',
            'accept_terms' => '1',
            // Ignored for signed-in users: they cannot register someone else.
            'owner_email' => 'other@example.com',
        ])->assertRedirect(route('tenant.dashboard', 'second-place'));

        $this->assertSame(2, $user->memberships()->count());
        $this->assertDatabaseMissing('users', ['email' => 'other@example.com']);
        $this->assertSame('second-place', session(config('tenancy.session_key')));
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function invalidPayloads(): array
    {
        return [
            'reserved slug' => [['slug' => 'platform'], 'slug'],
            'reserved slug r' => [['slug' => 'admin'], 'slug'],
            'uppercase/spaces normalised but invalid' => [['slug' => 'Mama Asha'], 'slug'],
            'leading hyphen' => [['slug' => '-mama'], 'slug'],
            'double hyphen' => [['slug' => 'mama--asha'], 'slug'],
            'too short' => [['slug' => 'ab'], 'slug'],
            'too long' => [['slug' => str_repeat('a', 51)], 'slug'],
            'script in slug' => [['slug' => '<script>'], 'slug'],
            'missing terms' => [['accept_terms' => null], 'accept_terms'],
            'weak password' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
            'password mismatch' => [['password_confirmation' => 'Different2026'], 'password'],
            'bad business type' => [['business_type' => 'casino'], 'business_type'],
            'honeypot filled' => [['website' => 'http://spam.example'], 'website'],
            'bad phone' => [['owner_phone' => 'call me'], 'owner_phone'],
            'missing name' => [['restaurant_name' => ''], 'restaurant_name'],
        ];
    }

    #[DataProvider('invalidPayloads')]
    public function test_invalid_registration_is_rejected_and_creates_nothing(array $overrides, string $field): void
    {
        $this->from('/register')->post('/register', $this->guestPayload($overrides))
            ->assertRedirect('/register')
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('tenants', 0);
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    public function test_taken_slug_and_existing_email_are_rejected(): void
    {
        $this->registerTenant(['slug' => 'mama-asha']);
        User::factory()->create(['email' => 'taken@example.com']);
        $tenants = Tenant::query()->count();

        $this->post('/register', $this->guestPayload())->assertSessionHasErrors('slug');
        $this->post('/register', $this->guestPayload(['slug' => 'new-one', 'owner_email' => 'TAKEN@example.com']))
            ->assertSessionHasErrors('owner_email');

        $this->assertSame($tenants, Tenant::query()->count());
    }

    public function test_registration_can_be_disabled(): void
    {
        config(['tenancy.registration.enabled' => false]);

        $this->get('/register')->assertNotFound();
        $this->post('/register', $this->guestPayload())->assertForbidden();
        $this->assertDatabaseCount('tenants', 0);
    }

    public function test_registration_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/register', $this->guestPayload(['slug' => 'x', 'owner_email' => "a{$i}@example.com"]));
        }

        $this->post('/register', $this->guestPayload())->assertStatus(429);
    }

    public function test_draft_menu_and_pending_restaurant_are_not_public(): void
    {
        $this->post('/register', $this->guestPayload());

        $this->get('/r/mama-asha')->assertNotFound();
        $this->get('/r/mama-asha/menu')->assertNotFound();
        $this->get('/q/'.Menu::acrossTenants()->sole()->public_id)->assertNotFound();
    }

    public function test_verified_owner_of_pending_restaurant_can_prepare_it(): void
    {
        $this->post('/register', $this->guestPayload());
        $owner = User::query()->where('email', 'asha@example.com')->sole();
        $owner->markEmailAsVerified();

        $this->actingAs($owner)->get('/app/mama-asha/dashboard')
            ->assertOk()
            ->assertSee('Awaiting approval')
            ->assertSee('Main Branch');

        $this->assertSame(1, Branch::acrossTenants()->count());
        $this->assertSame(1, TenantMembership::acrossTenants()->count());
    }
}
