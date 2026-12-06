<?php

namespace Tests\Feature\Console;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class PlatformRoleCommandsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessCatalog();
    }

    public function test_grant_and_revoke_platform_role(): void
    {
        $user = User::factory()->create(['email' => 'staff@example.com']);

        $this->artisan('mezaplus:platform:role', ['action' => 'grant', 'email' => 'STAFF@example.com', 'role' => 'support'])->assertSuccessful();
        $this->assertTrue(Gate::forUser($user)->allows('platform.tenants.view'));
        $this->assertFalse(Gate::forUser($user)->allows('platform.tenants.status'));

        $this->artisan('mezaplus:platform:role', ['action' => 'revoke', 'email' => 'staff@example.com', 'role' => 'support'])->assertSuccessful();
        $this->assertFalse(Gate::forUser($user)->allows('platform.access'));
    }

    public function test_last_platform_owner_cannot_be_revoked(): void
    {
        $first = User::factory()->create(['email' => 'first@example.com']);
        $second = User::factory()->create(['email' => 'second@example.com']);

        $this->artisan('mezaplus:platform:role', ['action' => 'grant', 'email' => 'first@example.com', 'role' => 'owner'])->assertSuccessful();
        $this->artisan('mezaplus:platform:role', ['action' => 'revoke', 'email' => 'first@example.com', 'role' => 'owner'])->assertFailed();
        $this->assertTrue(Gate::forUser($first)->allows('platform.settings.manage'));

        $this->artisan('mezaplus:platform:role', ['action' => 'grant', 'email' => 'second@example.com', 'role' => 'owner'])->assertSuccessful();
        $this->artisan('mezaplus:platform:role', ['action' => 'revoke', 'email' => 'first@example.com', 'role' => 'owner'])->assertSuccessful();
        $this->assertFalse(Gate::forUser($first)->allows('platform.access'));
        $this->assertTrue(Gate::forUser($second)->allows('platform.access'));
    }

    public function test_role_command_rejects_bad_input(): void
    {
        User::factory()->create(['email' => 'staff@example.com']);

        $this->artisan('mezaplus:platform:role', ['action' => 'grant', 'email' => 'staff@example.com', 'role' => 'superuser'])->assertFailed();
        $this->artisan('mezaplus:platform:role', ['action' => 'delete', 'email' => 'staff@example.com'])->assertFailed();
        $this->artisan('mezaplus:platform:role', ['action' => 'grant', 'email' => 'nobody@example.com'])->assertFailed();
        $this->assertDatabaseCount('platform_user_roles', 0);
    }

    public function test_bootstrap_owners_upgrades_the_legacy_allow_list_once(): void
    {
        $listed = User::factory()->create(['email' => 'boss@example.com']);
        $other = User::factory()->create();
        config(['mezaplus.platform_owner_emails' => ['boss@example.com', 'missing@example.com']]);

        $this->artisan('mezaplus:platform:bootstrap-owners')
            ->expectsOutputToContain('Granted owner to boss@example.com')
            ->expectsOutputToContain('Skipped missing@example.com')
            ->assertSuccessful();
        $this->artisan('mezaplus:platform:bootstrap-owners')->assertSuccessful();

        $this->assertTrue(Gate::forUser($listed)->allows('platform.settings.manage'));
        $this->assertFalse(Gate::forUser($other)->allows('platform.access'));
        $this->assertDatabaseCount('platform_user_roles', 1);
    }
}
