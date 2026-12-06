<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/platform/dashboard')->assertRedirect(route('login'));
        $this->get('/platform/settings')->assertRedirect(route('login'));
    }

    public function test_ordinary_user_is_forbidden(): void
    {
        $this->actingAs(User::factory()->create())->get('/platform/dashboard')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/platform/settings')->assertForbidden();
    }

    public function test_platform_owner_can_open_platform_area(): void
    {
        $owner = $this->platformOwner();

        $this->actingAs($owner)->get('/platform/dashboard')
            ->assertOk()
            ->assertSee('data-layout="platform"', false)
            ->assertSee(route('platform.settings.index'), false);

        $this->actingAs($owner)->get('/account')->assertSee('Platform administration');
    }

    public function test_owner_email_match_is_case_insensitive(): void
    {
        $owner = User::factory()->create(['email' => 'boss@example.com']);
        config(['mezaplus.platform_owner_emails' => ['boss@example.com']]);
        $owner->forceFill(['email' => 'Boss@Example.com'])->save();

        $this->actingAs($owner)->get('/platform/dashboard')->assertOk();
    }

    public function test_unverified_owner_must_verify_first(): void
    {
        $owner = $this->platformOwner(['email_verified_at' => null]);

        $this->actingAs($owner)->get('/platform/dashboard')->assertRedirect(route('verification.notice'));
    }

    public function test_suspended_owner_is_signed_out(): void
    {
        $owner = $this->platformOwner(['status' => 'suspended']);

        $this->actingAs($owner)->get('/platform/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_empty_allow_list_grants_nobody(): void
    {
        config(['mezaplus.platform_owner_emails' => []]);

        $this->actingAs(User::factory()->create())->get('/platform/dashboard')->assertForbidden();
    }
}
