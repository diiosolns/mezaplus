<?php

namespace Tests\Feature\Access;

use App\Exceptions\Access\InvitationResendLimited;
use App\Models\Access\Role;
use App\Models\Tenancy\EmployeeInvitation;
use App\Models\Tenancy\Tenant;
use App\Models\Tenancy\TenantMembership;
use App\Models\User;
use App\Notifications\Tenancy\EmployeeInvitationNotification;
use App\Services\Access\EmployeeService;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Invitations (ADR-0013): hashed, expiring, single-use tokens bound to the invited email;
 * existing users across restaurants; replay, expiry, revocation and re-validation of the
 * inviter's authority at acceptance.
 */
class EmployeeInvitationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $result = $this->registerTenant(['slug' => 'mama-lishe']);
        $this->tenant = $result->tenant;
        $this->owner = $result->owner;
    }

    private function roleId(string $code): string
    {
        return Role::query()->forTenant($this->tenant->id)->where('code', $code)->firstOrFail()->public_id;
    }

    /** Invites through the real HTTP route and returns the emailed plain token. */
    private function invite(string $email, array $overrides = [], ?User $as = null): string
    {
        $this->actingAs($as ?? $this->owner)
            ->post($this->tenantUrl($this->tenant, 'employees'), $overrides + [
                'method' => 'invite',
                'email' => $email,
                'name' => 'Asha Juma',
                'roles' => [$this->roleId('waiter')],
                'branch_scope' => 'all',
            ])->assertSessionHasNoErrors()->assertRedirect();

        $token = null;
        Notification::assertSentTo(new AnonymousNotifiable, EmployeeInvitationNotification::class, function ($n, $channels, $notifiable) use ($email, &$token) {
            if ($notifiable->routes['mail'] === $email) {
                $token = $n->plainToken;

                return true;
            }

            return false;
        });
        auth()->logout();
        $this->flushSession();

        return $token;
    }

    public function test_invitation_is_stored_hashed_and_emailed_encrypted(): void
    {
        $token = $this->invite('asha@example.com');

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        $row = DB::table('employee_invitations')->first();
        $this->assertSame(hash('sha256', $token), $row->token_hash);
        $this->assertStringNotContainsString($token, json_encode($row));
        $this->assertSame('asha@example.com', $row->email);
        $this->assertTrue(now()->addDays(7)->subMinute()->lt($row->expires_at));
        $this->assertInstanceOf(ShouldBeEncrypted::class, new EmployeeInvitationNotification('R', 'I', $token, now(), 'en'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'employee.invited', 'tenant_id' => $this->tenant->id]);
        $this->assertDatabaseCount('tenant_memberships', 1); // no access until accepted
    }

    public function test_new_person_registers_from_the_invitation_and_joins(): void
    {
        $token = $this->invite('asha@example.com');

        $this->get('/invitations/'.$token)->assertOk()->assertSee('Create account and join')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        $this->post('/invitations/'.$token.'/register', [
            'name' => 'Asha Juma',
            'password' => 'Secret12345',
            'password_confirmation' => 'Secret12345',
            'accept_terms' => '1',
        ])->assertRedirect(route('tenant.dashboard', ['tenant' => 'mama-lishe']));

        $user = User::query()->where('email', 'asha@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->hasVerifiedEmail());
        $membership = TenantMembership::acrossTenants()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame(['waiter'], $membership->roles()->pluck('code')->all());
        $this->assertNotNull(EmployeeInvitation::acrossTenants()->first()->accepted_at);

        $this->get($this->tenantUrl($this->tenant, 'dashboard'))->assertOk();
        $this->get($this->tenantUrl($this->tenant, 'employees'))->assertForbidden(); // waiter
    }

    public function test_existing_user_of_another_restaurant_signs_in_and_accepts(): void
    {
        $other = $this->registerTenant(['slug' => 'other-place']);
        $member = $other->owner;
        $token = $this->invite($member->email);

        $this->get('/invitations/'.$token)->assertOk()->assertSee('Sign in to accept');
        $this->actingAs($member)->get('/invitations/'.$token)->assertOk()->assertSee('Accept invitation');
        $this->actingAs($member)->post('/invitations/'.$token.'/accept')->assertRedirect(route('tenant.dashboard', ['tenant' => 'mama-lishe']));

        $this->assertSame(2, TenantMembership::acrossTenants()->where('user_id', $member->id)->where('status', 'active')->count());
        $this->actingAs($member)->get($this->tenantUrl($other->tenant, 'employees'))->assertOk(); // still owner there
        $this->actingAs($member)->get($this->tenantUrl($this->tenant, 'employees'))->assertForbidden(); // waiter here
    }

    public function test_invitation_cannot_be_replayed(): void
    {
        $token = $this->invite('asha@example.com');
        $user = User::factory()->create(['email' => 'asha@example.com']);

        $this->actingAs($user)->post('/invitations/'.$token.'/accept')->assertRedirect();
        $this->actingAs($user)->post('/invitations/'.$token.'/accept')
            ->assertRedirect('/invitations/'.$token)->assertSessionHas('error');
        $this->get('/invitations/'.$token)->assertStatus(410);

        $this->assertSame(1, TenantMembership::acrossTenants()->where('user_id', $user->id)->count());
        $this->assertSame(1, DB::table('activity_logs')->where('action', 'employee.invitation_accepted')->count());
    }

    public function test_invitation_is_bound_to_the_invited_email(): void
    {
        $token = $this->invite('asha@example.com');
        $intruder = User::factory()->create(['email' => 'intruder@example.com']);

        $this->actingAs($intruder)->get('/invitations/'.$token)->assertOk()->assertSee('this invitation is for asha@example.com', false);
        $this->actingAs($intruder)->post('/invitations/'.$token.'/accept')->assertSessionHas('error');

        $this->assertSame(0, TenantMembership::acrossTenants()->where('user_id', $intruder->id)->count());
        $this->assertNull(EmployeeInvitation::acrossTenants()->first()->accepted_at);
    }

    public function test_guest_cannot_register_an_account_that_already_exists(): void
    {
        $token = $this->invite('asha@example.com');
        User::factory()->create(['email' => 'asha@example.com']);

        $this->post('/invitations/'.$token.'/register', [
            'name' => 'Asha', 'password' => 'Secret12345', 'password_confirmation' => 'Secret12345', 'accept_terms' => '1',
        ])->assertSessionHasErrors('name');
        $this->assertGuest();
    }

    public function test_expired_invitation_is_refused(): void
    {
        $token = $this->invite('asha@example.com');
        $this->travel(8)->days();
        $user = User::factory()->create(['email' => 'asha@example.com']);

        $this->get('/invitations/'.$token)->assertStatus(410);
        $this->actingAs($user)->post('/invitations/'.$token.'/accept')->assertSessionHas('error');
        $this->assertSame(0, TenantMembership::acrossTenants()->where('user_id', $user->id)->count());
    }

    public function test_revoked_invitation_is_refused_and_unknown_tokens_look_the_same(): void
    {
        $token = $this->invite('asha@example.com');
        $invitation = EmployeeInvitation::acrossTenants()->firstOrFail();

        $this->inTenant($this->tenant, fn () => app(EmployeeService::class)->revoke($invitation, $this->owner));

        $this->get('/invitations/'.$token)->assertStatus(410);
        $this->get('/invitations/'.str_repeat('a', 64))->assertStatus(410);
        $this->get('/invitations/not-a-token')->assertNotFound();
    }

    public function test_resend_replaces_the_token_and_is_limited(): void
    {
        $first = $this->invite('asha@example.com');
        $invitation = EmployeeInvitation::acrossTenants()->firstOrFail();
        $service = app(EmployeeService::class);

        // Too soon.
        $this->expectsExceptionInClosure(fn () => $this->inTenant($this->tenant, fn () => $service->resend($invitation, $this->owner)), InvitationResendLimited::class);

        $this->travel(2)->minutes();
        $second = $this->inTenant($this->tenant, fn () => $service->resend($invitation, $this->owner))->plainToken;

        $this->assertNotSame($first, $second);
        $this->get('/invitations/'.$first)->assertStatus(410);
        $this->get('/invitations/'.$second)->assertOk();
        $this->assertSame(2, $invitation->refresh()->send_count);
    }

    public function test_only_one_open_invitation_per_email(): void
    {
        $this->invite('asha@example.com');

        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, 'employees'), [
            'method' => 'invite', 'email' => 'ASHA@example.com', 'roles' => [$this->roleId('waiter')], 'branch_scope' => 'all',
        ])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('employee_invitations', 1);
    }

    public function test_active_members_cannot_be_invited_again(): void
    {
        $member = $this->addMember($this->tenant, 'cashier');

        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, 'employees'), [
            'method' => 'invite', 'email' => $member->user->email, 'roles' => [$this->roleId('waiter')], 'branch_scope' => 'all',
        ])->assertSessionHasErrors('email');
    }

    public function test_acceptance_rechecks_the_inviters_current_authority(): void
    {
        $manager = $this->addMember($this->tenant, 'manager');
        $token = $this->invite('asha@example.com', ['roles' => [$this->roleId('cashier')]], $manager->user);

        // The manager is demoted to waiter: they could no longer hand out the cashier role.
        $this->inTenant($this->tenant, function () use ($manager) {
            $manager->roles()->sync([Role::query()->forTenant($this->tenant->id)->where('code', 'waiter')->value('id') => ['tenant_id' => $this->tenant->id]]);
        });

        $user = User::factory()->create(['email' => 'asha@example.com']);
        $this->actingAs($user)->post('/invitations/'.$token.'/accept')->assertSessionHas('error');
        $this->assertSame(0, TenantMembership::acrossTenants()->where('user_id', $user->id)->count());
    }

    public function test_invitation_from_a_deactivated_inviter_cannot_be_accepted(): void
    {
        $manager = $this->addMember($this->tenant, 'manager');
        $token = $this->invite('asha@example.com', [], $manager->user);
        $this->inTenant($this->tenant, fn () => app(EmployeeService::class)->deactivate($manager, $this->owner));

        $user = User::factory()->create(['email' => 'asha@example.com']);
        $this->actingAs($user)->post('/invitations/'.$token.'/accept')->assertSessionHas('error');
        $this->assertSame(0, TenantMembership::acrossTenants()->where('user_id', $user->id)->count());
    }

    public function test_invitations_for_suspended_restaurants_cannot_be_accepted(): void
    {
        $token = $this->invite('asha@example.com');
        $this->tenant->forceFill(['status' => 'suspended'])->save();

        $this->get('/invitations/'.$token)->assertStatus(410);
    }

    public function test_former_employee_rejoins_with_the_new_access(): void
    {
        $member = $this->addMember($this->tenant, 'manager');
        $this->inTenant($this->tenant, fn () => app(EmployeeService::class)->deactivate($member, $this->owner));

        $token = $this->invite($member->user->email);
        $this->actingAs($member->user)->post('/invitations/'.$token.'/accept')->assertRedirect();

        $member->refresh();
        $this->assertTrue($member->isActive());
        $this->assertNull($member->deactivated_at);
        $this->assertSame(['waiter'], $this->inTenant($this->tenant, fn () => $member->roles()->pluck('code')->all()));
    }

    public function test_invitation_lists_are_tenant_isolated(): void
    {
        $this->invite('asha@example.com');
        $other = $this->registerTenant(['slug' => 'other-place']);

        $this->actingAs($other->owner)->get($this->tenantUrl($other->tenant, 'employees'))->assertOk()->assertDontSee('asha@example.com');
        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, 'employees'))->assertOk()->assertSee('asha@example.com');
    }

    private function expectsExceptionInClosure(\Closure $callback, string $class): void
    {
        try {
            $callback();
            $this->fail("Expected {$class}");
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class, $e);
        }
    }
}
