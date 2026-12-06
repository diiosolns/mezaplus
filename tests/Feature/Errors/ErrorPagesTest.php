<?php

namespace Tests\Feature\Errors;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/__test/abort/{code}', fn (int $code) => abort($code));
        Route::middleware('web')->get('/__test/boom', fn () => throw new \RuntimeException('secret-internal-detail'));
    }

    /** @return array<string, array{int, string}> */
    public static function codes(): array
    {
        return [
            '401' => [401, 'Sign-in required'],
            '403' => [403, 'Access denied'],
            '404' => [404, 'Page not found'],
            '419' => [419, 'Page expired'],
            '429' => [429, 'Too many requests'],
            '500' => [500, 'Something went wrong'],
            '503' => [503, 'Down for maintenance'],
        ];
    }

    #[DataProvider('codes')]
    public function test_custom_error_page_renders(int $code, string $title): void
    {
        $this->get('/__test/abort/'.$code)
            ->assertStatus($code)
            ->assertSee($title)
            ->assertSee('data-layout="error"', false)
            ->assertSee('data-error-return', false);
    }

    public function test_unknown_url_uses_custom_404_with_home_link_and_locale(): void
    {
        $this->get('/does-not-exist')->assertNotFound()->assertSee('Page not found')->assertSee('href="'.route('home').'"', false);

        $this->withSession(['locale' => 'sw'])->get('/does-not-exist')->assertSee('Ukurasa haupatikani');
    }

    public function test_return_link_depends_on_context(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/account/nope')->assertSee('href="'.route('account.dashboard').'"', false)
            ->assertSee('data-error-area="tenant"', false);

        $this->get('/r/mama-lishe/missing')->assertSee('href="'.url('r/mama-lishe').'"', false)
            ->assertSee('data-error-area="customer"', false);

        $owner = $this->platformOwner();
        $this->actingAs($owner)->get('/platform/nope')->assertSee('href="'.route('platform.dashboard').'"', false);
    }

    public function test_return_link_ignores_referer_and_unsafe_paths(): void
    {
        $this->get('/r/<script>/x', ['Referer' => 'https://evil.example/phish'])
            ->assertNotFound()
            ->assertDontSee('evil.example')
            ->assertDontSee('r/<script>', false)
            ->assertDontSee('r/%3Cscript', false)
            ->assertSee('href="'.route('home').'"', false);
    }

    public function test_server_error_hides_details_when_debug_is_off(): void
    {
        config(['app.debug' => false]);

        $this->get('/__test/boom')
            ->assertStatus(500)
            ->assertSee('Something went wrong')
            ->assertDontSee('secret-internal-detail')
            ->assertDontSee('RuntimeException');
    }

    public function test_maintenance_mode_shows_503_page(): void
    {
        $this->artisan('down')->assertSuccessful();

        try {
            $this->get('/')->assertStatus(503)->assertSee('Down for maintenance');
        } finally {
            $this->artisan('up');
        }
    }
}
