<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_can_be_confirmed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/confirm-password')->assertOk();
        $this->actingAs($user)->post('/confirm-password', ['password' => 'password-for-tests-1'])
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('auth.password_confirmed_at');
    }

    public function test_wrong_password_is_not_confirmed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/confirm-password', ['password' => 'wrong'])
            ->assertSessionHasErrors('password')->assertSessionMissing('auth.password_confirmed_at');
    }

    public function test_guest_cannot_confirm_password(): void
    {
        $this->get('/confirm-password')->assertRedirect(route('login'));
    }
}
