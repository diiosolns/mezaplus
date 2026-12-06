<?php

namespace Tests\Feature\Console;

use App\Models\User;
use App\Services\Platform\PlatformSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_admin_is_created_with_prompted_password(): void
    {
        $this->seedAccessCatalog();

        $this->artisan('mezaplus:create-platform-admin')
            ->expectsQuestion('Full name', 'Platform Owner')
            ->expectsQuestion('Email address', 'Owner@Example.com')
            ->expectsQuestion('Password (min 10 characters, letters and numbers)', 'Sup3rSecretPass')
            ->expectsQuestion('Confirm password', 'Sup3rSecretPass')
            ->expectsOutputToContain('with the platform role "owner"')
            ->assertSuccessful();

        $user = User::where('email', 'owner@example.com')->sole();
        $this->assertTrue(Hash::check('Sup3rSecretPass', $user->password));
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue(Gate::forUser($user)->allows('platform.access'));
        $this->assertSame(['owner'], $user->platformRoles()->pluck('code')->all());
    }

    public function test_platform_admin_rejects_weak_or_mismatched_password(): void
    {
        $this->artisan('mezaplus:create-platform-admin', ['--name' => 'X', '--email' => 'x@example.com'])
            ->expectsQuestion('Password (min 10 characters, letters and numbers)', 'short')
            ->expectsQuestion('Confirm password', 'different')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_platform_admin_refuses_non_interactive_mode(): void
    {
        $this->artisan('mezaplus:create-platform-admin', ['--no-interaction' => true])->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_contact_command_shows_and_updates(): void
    {
        $this->artisan('mezaplus:platform:contact')->expectsOutputToContain('support@mezaplus.nizybit.pw')->assertSuccessful();

        $this->artisan('mezaplus:platform:contact', ['--phone' => '+255 700 111 222'])->assertSuccessful();
        $this->assertSame('+255700111222', app(PlatformSettingsService::class)->contactDetails()->phone);

        $this->artisan('mezaplus:platform:contact', ['--email' => 'bad'])->assertFailed();
        $this->assertSame('support@mezaplus.nizybit.pw', app(PlatformSettingsService::class)->contactDetails()->email);
    }
}
