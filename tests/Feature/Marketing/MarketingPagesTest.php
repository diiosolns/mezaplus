<?php

namespace Tests\Feature\Marketing;

use App\Models\User;
use App\Services\Platform\PlatformSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MarketingPagesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, string}> */
    public static function pages(): array
    {
        return [
            'home' => ['/', 'Your menu, offers and loyalty'],
            'features' => ['/features', 'none are available to restaurants yet'],
            'pricing' => ['/pricing', 'Proposed pricing.'],
            'demo' => ['/demo', 'Request a demo'],
            'faq' => ['/faq', 'Frequently asked questions'],
            'contact' => ['/contact', 'Contact us'],
        ];
    }

    #[DataProvider('pages')]
    public function test_marketing_page_renders_with_marketing_layout(string $uri, string $text): void
    {
        $this->get($uri)
            ->assertOk()
            ->assertSee('data-layout="marketing"', false)
            ->assertSee($text);
    }

    #[DataProvider('pages')]
    public function test_marketing_page_renders_in_swahili(string $uri, string $englishText): void
    {
        $this->withSession(['locale' => 'sw'])
            ->get($uri)
            ->assertOk()
            ->assertSee('<html lang="sw"', false)
            ->assertSee('Changanua. Gundua. Furahia. Rudi.')
            ->assertDontSee($englishText);
    }

    public function test_pricing_shows_indicative_tzs_plans_without_purchase(): void
    {
        $this->get('/pricing')
            ->assertOk()
            ->assertSee('TZS 20,000')
            ->assertSee('TZS 50,000')
            ->assertSee('TZS 100,000')
            ->assertSee('online card payment is not available yet')
            ->assertDontSee('Buy now');
    }

    public function test_features_page_does_not_advertise_features_as_live(): void
    {
        $this->get('/features')
            ->assertSee('Coming soon')
            ->assertDontSee('Available now');
    }

    public function test_contact_details_come_from_platform_settings(): void
    {
        $this->get('/contact')
            ->assertSee('+255 752 194 092')
            ->assertSee('support@mezaplus.nizybit.pw')
            ->assertSee('https://wa.me/255752194092', false);

        app(PlatformSettingsService::class)->setMany([
            PlatformSettingsService::CONTACT_PHONE => '+255700000001',
            PlatformSettingsService::CONTACT_EMAIL => 'hello@example.org',
        ]);

        $this->get('/contact')
            ->assertSee('+255 700 000 001')
            ->assertSee('hello@example.org')
            ->assertDontSee('support@mezaplus.nizybit.pw');

        $this->get('/')->assertSee('hello@example.org');
    }

    public function test_guest_sees_sign_in_link_and_user_sees_menu(): void
    {
        $this->get('/')->assertSee(route('login'), false);

        $user = User::factory()->create(['name' => 'Asha Juma']);
        $this->actingAs($user)->get('/')->assertSee('Asha Juma')->assertSee(route('logout'), false);
    }
}
