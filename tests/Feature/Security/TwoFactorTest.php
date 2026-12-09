<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Services\Access\TwoFactorService;
use App\Support\Security\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Two-step sign-in (SRS §12 "optional owner MFA", ADR-0022 §1): enrolment, the second sign-in
 * step, single use of codes, recovery codes, the platform requirement and the audited reset.
 */
class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    public function test_totp_matches_the_rfc_6238_test_vectors(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');
        $this->assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret);
        $this->assertSame('287082', Totp::code($secret, Totp::step(59)));
        $this->assertSame('081804', Totp::code($secret, Totp::step(1111111109)));
        $this->assertSame('005924', Totp::code($secret, Totp::step(1234567890)));
        $this->assertSame('12345678901234567890', Totp::base32Decode($secret));
        // Drift of one step either way is accepted; two is not; a used step is refused.
        $now = 1111111109;
        $this->assertNotNull(Totp::verify($secret, Totp::code($secret, Totp::step($now) - 1), null, 1, $now));
        $this->assertNull(Totp::verify($secret, Totp::code($secret, Totp::step($now) - 2), null, 1, $now));
        $this->assertNull(Totp::verify($secret, Totp::code($secret, Totp::step($now)), Totp::step($now), 1, $now));
        $this->assertNull(Totp::verify($secret, 'abcdef'));
    }

    /** @return array{0: User, 1: string, 2: list<string>} */
    private function enrolled(?User $user = null): array
    {
        $user ??= User::factory()->create(['email' => 'owner@example.com']);
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
        $this->post(route('account.security.two-factor.start'))->assertRedirect(route('account.security'));
        $secret = session('two_factor.setup_secret');
        $this->assertIsString($secret);
        $page = $this->get(route('account.security'))->assertOk()->assertSee('<svg', false)->assertSee(trim(chunk_split($secret, 4, ' ')));
        $this->post(route('account.security.two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $response = $this->post(route('account.security.two-factor.confirm'), ['code' => Totp::code($secret, Totp::step())]);
        $response->assertRedirect(route('account.security'))->assertSessionHas('two_factor.recovery_codes');
        $codes = session('two_factor.recovery_codes');
        auth()->logout();
        DB::table('users')->where('id', $user->id)->update(['two_factor_last_step' => null]);

        return [$user->fresh(), $secret, $codes];
    }

    public function test_a_user_turns_it_on_and_the_secret_is_stored_encrypted(): void
    {
        [$user, $secret, $codes] = $this->enrolled();

        $this->assertNotNull($user->two_factor_confirmed_at);
        $this->assertCount(10, $codes);
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{5}-[A-Z2-9]{5}$/', $codes[0]);
        $raw = DB::table('users')->where('id', $user->id)->first();
        $this->assertNotSame($secret, $raw->two_factor_secret);
        $this->assertStringNotContainsString($codes[0], (string) $raw->two_factor_recovery_codes);
        $this->assertDatabaseHas('activity_logs', ['action' => 'user.two_factor_enabled', 'actor_id' => $user->id]);
        $this->assertArrayNotHasKey('two_factor_secret', $user->toArray());
    }

    public function test_changes_need_a_recent_password_confirmation(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('account.security'))->assertRedirect(route('password.confirm'));
        $this->actingAs($user)->post(route('account.security.two-factor.start'))->assertRedirect(route('account.security'));
        $this->assertNull(session('two_factor.setup_secret'));
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time() - 3600])
            ->post(route('account.security.two-factor.start'))->assertRedirect(route('account.security'));
        $this->assertNull(session('two_factor.setup_secret'));
    }

    public function test_sign_in_asks_for_the_code_after_the_password(): void
    {
        [$user, $secret] = $this->enrolled();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests-1'])
            ->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get(route('account.dashboard'))->assertRedirect(route('login'));
        $this->get(route('two-factor.challenge'))->assertOk()->assertSee(__('Two-step sign-in'));

        $this->post(route('two-factor.challenge.store'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $code = Totp::code($secret, Totp::step());
        $this->post(route('two-factor.challenge.store'), ['code' => $code])->assertRedirect(route('account.dashboard'));
        $this->assertAuthenticatedAs($user);

        // The same code cannot be used again (stolen or shoulder-surfed).
        auth()->logout();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests-1']);
        $this->post(route('two-factor.challenge.store'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_a_recovery_code_works_once(): void
    {
        [$user, , $codes] = $this->enrolled();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests-1']);
        $this->post(route('two-factor.challenge.store'), ['code' => strtolower($codes[3])])->assertRedirect(route('account.dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertSame(9, app(TwoFactorService::class)->remainingRecoveryCodes($user->fresh()));
        $this->assertDatabaseHas('activity_logs', ['action' => 'user.two_factor_recovery_code_used']);

        auth()->logout();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests-1']);
        $this->post(route('two-factor.challenge.store'), ['code' => $codes[3]])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_five_wrong_codes_end_the_pending_sign_in_and_it_expires(): void
    {
        [$user] = $this->enrolled();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests-1']);
        for ($i = 1; $i < 5; $i++) {
            $this->post(route('two-factor.challenge.store'), ['code' => '000000'])->assertSessionHasErrors('code');
        }
        $this->post(route('two-factor.challenge.store'), ['code' => '000000'])->assertRedirect(route('login'));
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests-1']);
        $this->travel(6)->minutes();
        $this->post(route('two-factor.challenge.store'), ['code' => '000000'])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_wrong_password_never_reaches_the_second_step(): void
    {
        [$user] = $this->enrolled();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
    }

    public function test_a_restaurant_owner_may_turn_it_off_and_renew_recovery_codes(): void
    {
        [$user] = $this->enrolled();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

        $this->post(route('account.security.two-factor.recovery-codes'))->assertSessionHas('two_factor.recovery_codes');
        $this->delete(route('account.security.two-factor.disable'))->assertSessionHas('status');
        $this->assertNull($user->fresh()->two_factor_confirmed_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'user.two_factor_disabled']);

        // Without it, sign-in is one step again.
        auth()->logout();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests-1'])->assertRedirect(route('account.dashboard'));
    }

    public function test_platform_users_must_enrol_and_cannot_turn_it_off(): void
    {
        config(['mezaplus.security.two_factor_required_for_platform' => true]);
        $admin = $this->platformOwner(role: 'administrator');

        $this->actingAs($admin)->get('/platform/dashboard')->assertRedirect(route('account.security'));
        $this->actingAs($admin)->get('/platform/users')->assertRedirect(route('account.security'));

        [$admin] = $this->enrolled($admin);
        $this->actingAs($admin)->get('/platform/dashboard')->assertOk();

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('account.security.two-factor.disable'))->assertSessionHas('error');
        $this->assertNotNull($admin->fresh()->two_factor_confirmed_at);

        // Restaurant staff are not affected by the platform requirement.
        $staff = User::factory()->create();
        $this->assertFalse(app(TwoFactorService::class)->required($staff));
    }

    public function test_support_reset_is_audited_and_limited(): void
    {
        $admin = $this->platformOwner(role: 'administrator');
        $support = $this->platformOwner(role: 'support');
        $owner = $this->platformOwner();
        [$target] = $this->enrolled(User::factory()->create());
        [$owner] = $this->enrolled($owner);

        $this->actingAs($support)->delete(route('platform.users.two-factor.reset', $target), ['two_factor_reason' => 'x'])->assertForbidden();
        $this->actingAs($admin)->delete(route('platform.users.two-factor.reset', $owner), ['two_factor_reason' => 'x'])->assertForbidden();
        $this->actingAs($admin)->get(route('platform.users.show', $target))->assertOk()->assertSee(__('Reset two-step sign-in'));
        $this->actingAs($admin)->delete(route('platform.users.two-factor.reset', $target))->assertSessionHasErrors('two_factor_reason');
        $this->actingAs($admin)->delete(route('platform.users.two-factor.reset', $target), ['two_factor_reason' => 'Lost phone, identity checked by call'])
            ->assertSessionHas('status');

        $this->assertNull($target->fresh()->two_factor_confirmed_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'platform.user.two_factor_reset', 'actor_id' => $admin->id]);
        $this->assertFalse(app(TwoFactorService::class)->canReset($admin, $admin));
        $this->assertTrue(app(TwoFactorService::class)->canReset($owner, $owner->fresh()) === false);
    }

    public function test_the_console_reset_needs_a_reason_and_is_audited(): void
    {
        [$owner] = $this->enrolled($this->platformOwner());

        $this->artisan('mezaplus:two-factor:reset', ['email' => 'nobody@example.com', '--reason' => 'Lost phone'])->assertFailed();
        $this->artisan('mezaplus:two-factor:reset', ['email' => $owner->email, '--no-interaction' => true])->assertFailed();
        $this->assertNotNull($owner->fresh()->two_factor_confirmed_at);

        $this->artisan('mezaplus:two-factor:reset', ['email' => $owner->email, '--reason' => 'Only owner lost phone; identity checked', '--no-interaction' => true])
            ->assertSuccessful();
        $this->assertNull($owner->fresh()->two_factor_secret);
        $this->assertDatabaseHas('activity_logs', ['action' => 'platform.user.two_factor_reset', 'actor_type' => 'system', 'subject_id' => $owner->id]);
        $this->artisan('mezaplus:two-factor:reset', ['email' => $owner->email, '--reason' => 'again', '--no-interaction' => true])
            ->expectsOutputToContain('nothing changed')->assertSuccessful();
    }
}
