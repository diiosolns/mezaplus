<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Views reference Vite assets; tests do not need a built manifest.
        $this->withoutVite();
    }

    protected function platformOwner(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        config(['mezaplus.platform_owner_emails' => [strtolower($user->email)]]);

        return $user;
    }
}
