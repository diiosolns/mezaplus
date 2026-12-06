<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_renders(): void
    {
        $this->get('/login')->assertOk()->assertSee('Sign in to your account')->assertSee('name="_token"', false);
    }

    public function test_user_can_sign_in_and_session_is_regenerated(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->get('/login');
        $oldSession = session()->getId();

        $this->post('/login', ['email' => 'OWNER@example.com', 'password' => 'password-for-tests-1'])
            ->assertRedirect(route('account.dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldSession, session()->getId());
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_wrong_password_is_rejected_with_generic_message(): void
    {
        User::factory()->create(['email' => 'owner@example.com']);

        $this->from('/login')->post('/login', ['email' => 'owner@example.com', 'password' => 'wrong-password'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => __('auth.failed')]);

        $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);

        $this->assertGuest();
    }

    public function test_login_is_throttled_after_five_failures(): void
    {
        User::factory()->create(['email' => 'owner@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'owner@example.com', 'password' => 'wrong-password']);
        }

        $response = $this->post('/login', ['email' => 'owner@example.com', 'password' => 'password-for-tests-1']);

        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many login attempts', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_suspended_user_cannot_sign_in(): void
    {
        User::factory()->suspended()->create(['email' => 'held@example.com']);

        $this->post('/login', ['email' => 'held@example.com', 'password' => 'password-for-tests-1'])
            ->assertSessionHasErrors(['email' => __('auth.inactive')]);

        $this->assertGuest();
    }

    public function test_user_suspended_mid_session_is_signed_out(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/account')->assertOk();

        $user->forceFill(['status' => 'suspended'])->save();

        $this->get('/account')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_user_can_sign_out_and_logout_requires_post(): void
    {
        $user = User::factory()->create();

        // GET is never routed to logout (the fallback answers 404) and must not sign the user out.
        $this->assertContains($this->actingAs($user)->get('/logout')->status(), [404, 405]);
        $this->assertAuthenticatedAs($user);

        $this->actingAs($user)->post('/logout')->assertRedirect(route('home'));
        $this->assertGuest();
    }

    public function test_authenticated_user_is_redirected_away_from_login(): void
    {
        $this->actingAs(User::factory()->create())->get('/login')->assertRedirect(route('account.dashboard'));
    }

    public function test_validation_errors_are_translated_to_swahili(): void
    {
        $this->withSession(['locale' => 'sw'])->post('/login', ['email' => '', 'password' => ''])
            ->assertSessionHasErrors(['email' => 'Sehemu ya barua pepe inahitajika.']);
    }
}
