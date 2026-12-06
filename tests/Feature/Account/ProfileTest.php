<?php

namespace Tests\Feature\Account;

use App\Livewire\Account\UpdatePassword;
use App\Livewire\Account\UpdatePreferences;
use App\Livewire\Account\UpdateProfileInformation;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/account/profile')->assertRedirect(route('login'));
        $this->get('/account')->assertRedirect(route('login'));
    }

    public function test_profile_page_renders_in_tenant_layout(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/account/profile')
            ->assertOk()
            ->assertSee('data-layout="tenant"', false)
            ->assertSeeLivewire(UpdateProfileInformation::class)
            ->assertSeeLivewire(UpdatePassword::class)
            ->assertSeeLivewire(UpdatePreferences::class);
    }

    public function test_unverified_user_can_still_open_profile_to_fix_email(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->get('/account/profile')->assertOk()->assertSee('Your email address is not verified.');
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(UpdateProfileInformation::class)
            ->set('name', 'Rehema Said')
            ->set('phone', '+255 752 000 111')
            ->call('save')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertSame('Rehema Said', $user->name);
        $this->assertSame('+255752000111', $user->phone);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_changing_email_requires_reverification(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(UpdateProfileInformation::class)
            ->set('email', 'New.Address@Example.com')
            ->call('save')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertSame('new.address@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_email_and_phone_must_be_unique_and_valid(): void
    {
        User::factory()->create(['email' => 'taken@example.com', 'phone' => '+255711111111']);
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(UpdateProfileInformation::class)
            ->set('email', 'taken@example.com')
            ->set('phone', '+255711111111')
            ->call('save')
            ->assertHasErrors(['email' => 'unique', 'phone' => 'unique']);

        Livewire::actingAs($user)->test(UpdateProfileInformation::class)
            ->set('name', '')
            ->set('phone', 'abc')
            ->call('save')
            ->assertHasErrors(['name' => 'required', 'phone' => 'regex']);
    }

    public function test_password_can_be_updated_with_current_password(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(UpdatePassword::class)
            ->set('current_password', 'password-for-tests-1')
            ->set('password', 'BrandNew12345')
            ->set('password_confirmation', 'BrandNew12345')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('password', '');

        $this->assertTrue(Hash::check('BrandNew12345', $user->fresh()->password));
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(UpdatePassword::class)
            ->set('current_password', 'not-my-password')
            ->set('password', 'BrandNew12345')
            ->set('password_confirmation', 'BrandNew12345')
            ->call('save')
            ->assertHasErrors(['current_password']);

        $this->assertTrue(Hash::check('password-for-tests-1', $user->fresh()->password));
    }

    public function test_password_update_attempts_are_throttled(): void
    {
        $user = User::factory()->create();
        $component = Livewire::actingAs($user)->test(UpdatePassword::class);

        for ($i = 0; $i < 5; $i++) {
            $component->set('current_password', 'wrong')->set('password', 'BrandNew12345')->set('password_confirmation', 'BrandNew12345')->call('save');
        }

        $component->set('current_password', 'password-for-tests-1')->call('save')->assertHasErrors('current_password');
        $this->assertTrue(Hash::check('password-for-tests-1', $user->fresh()->password));
    }

    public function test_preferences_are_saved(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(UpdatePreferences::class)
            ->set('locale', 'sw')
            ->set('theme', 'dark')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('account.profile'));

        $user->refresh();
        $this->assertSame('sw', $user->locale);
        $this->assertSame('dark', $user->theme->value);
    }

    public function test_invalid_preferences_are_rejected(): void
    {
        Livewire::actingAs(User::factory()->create())->test(UpdatePreferences::class)
            ->set('locale', 'fr')
            ->set('theme', 'purple')
            ->call('save')
            ->assertHasErrors(['locale', 'theme']);
    }

    public function test_dashboard_shows_empty_workspace_state_without_tenant_data(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/account')
            ->assertOk()
            ->assertSee('You are not a member of any restaurant yet.')
            ->assertDontSee('Platform administration');
    }

    public function test_status_is_not_mass_assignable(): void
    {
        $user = User::factory()->create();

        // Strict mode (non-production) raises; production silently discards the attribute.
        try {
            $user->fill(['status' => 'suspended']);
        } catch (MassAssignmentException) {
            // expected outside production
        }

        $this->assertSame('active', $user->fresh()->status->value);
        $this->assertNotContains('status', $user->getFillable());
    }
}
