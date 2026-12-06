<?php

namespace Tests\Feature\Preferences;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_switch_to_swahili(): void
    {
        $this->from('/features')->post('/locale', ['locale' => 'sw'])->assertRedirect('/features');

        $this->get('/features')->assertSee('<html lang="sw"', false)->assertSee('Huduma');
    }

    public function test_signed_in_user_locale_is_persisted(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/locale', ['locale' => 'sw']);

        $this->assertSame('sw', $user->fresh()->locale);
    }

    public function test_saved_user_locale_applies_on_new_session(): void
    {
        $user = User::factory()->create(['locale' => 'sw']);

        $this->actingAs($user)->get('/account')->assertSee('<html lang="sw"', false)->assertSee('Dashibodi');
    }

    public function test_unsupported_locale_is_rejected(): void
    {
        $this->post('/locale', ['locale' => 'fr'])->assertSessionHasErrors('locale');
        $this->get('/')->assertSee('<html lang="en"', false);
    }

    public function test_browser_language_is_used_when_no_choice_made(): void
    {
        $this->get('/', ['Accept-Language' => 'sw-TZ,sw;q=0.9,en;q=0.5'])->assertSee('<html lang="sw"', false);
        $this->get('/', ['Accept-Language' => 'fr-FR'])->assertSee('<html lang="en"', false);
    }
}
