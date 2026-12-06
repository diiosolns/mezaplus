<?php

namespace Tests\Feature\Preferences;

use App\Http\Controllers\Preferences\ThemeController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_theme_is_stored_in_cookie_and_rendered(): void
    {
        $this->postJson('/theme', ['theme' => 'dark'])
            ->assertOk()
            ->assertJson(['theme' => 'dark'])
            ->assertCookie(ThemeController::COOKIE, 'dark');

        $this->withCookie(ThemeController::COOKIE, 'dark')->get('/')
            ->assertSee('data-bs-theme="dark"', false);
    }

    public function test_default_theme_is_auto(): void
    {
        $this->get('/')->assertSee('data-bs-theme="light"', false)->assertSee('var pref = "auto"', false);
    }

    public function test_user_theme_is_persisted_and_overrides_cookie(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/theme', ['theme' => 'dark'])->assertRedirect();
        $this->assertSame('dark', $user->fresh()->theme->value);

        $this->actingAs($user->fresh())->withCookie(ThemeController::COOKIE, 'light')->get('/account')
            ->assertSee('data-bs-theme="dark"', false);
    }

    public function test_invalid_theme_is_rejected(): void
    {
        $this->postJson('/theme', ['theme' => '"><script>'])->assertUnprocessable();
        $this->withCookie(ThemeController::COOKIE, '"><script>')->get('/')
            ->assertSee('data-bs-theme="light"', false)
            ->assertDontSee('"><script>', false);
    }

    public function test_theme_endpoint_requires_csrf_token_outside_tests(): void
    {
        // CSRF middleware is bypassed by the test runner; assert the route is in the web group.
        $route = app('router')->getRoutes()->getByName('preferences.theme');
        $this->assertContains('web', $route->gatherMiddleware());
    }
}
