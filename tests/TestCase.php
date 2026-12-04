<?php

namespace Tests;

use App\Auth\TwoFactor;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** Angemeldet mit bestätigtem zweitem Faktor (erfundenes Konto). */
    protected function signIn(string $role = 'admin'): User
    {
        $user = User::factory()->role($role)->withTwoFactor()->create();
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);

        return $user;
    }
}
