<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unverified_user_is_sent_to_verification_notice(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get('/account')->assertRedirect(route('verification.notice'));
        $this->actingAs($user)->get('/verify-email')->assertOk()->assertSee('Verify your email');
    }

    public function test_email_can_be_verified_with_signed_link(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1($user->email)]);

        $this->actingAs($user)->get($url)->assertRedirect(route('account.dashboard', absolute: false).'?verified=1');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_wrong_hash_or_unsigned_link_does_not_verify(): void
    {
        $user = User::factory()->unverified()->create();

        $bad = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1('other@example.com')]);
        $this->actingAs($user)->get($bad)->assertForbidden();

        $this->actingAs($user)->get('/verify-email/'.$user->id.'/'.sha1($user->email))->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_link_for_another_user_does_not_verify(): void
    {
        $victim = User::factory()->unverified()->create();
        $attacker = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $victim->id, 'hash' => sha1($victim->email)]);

        $this->actingAs($attacker)->get($url)->assertForbidden();
        $this->assertFalse($victim->fresh()->hasVerifiedEmail());
    }

    public function test_verification_email_can_be_resent_and_is_throttled(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->post('/email/verification-notification')->assertSessionHas('status', 'verification-link-sent');
        Notification::assertSentTo($user, VerifyEmail::class);

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->post('/email/verification-notification');
        }
        $this->actingAs($user)->post('/email/verification-notification')->assertStatus(429);
    }
}
