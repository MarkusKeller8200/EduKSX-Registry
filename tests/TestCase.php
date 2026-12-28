<?php

namespace Tests;

use App\Access\AccountAdministration;
use App\Auth\TwoFactor;
use App\Models\User;
use Closure;
use EduKSX\Core\Accounts\AccountRights;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Gate;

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

    /** Konto sperren wie auf der Kontoseite, mit frischer Bestätigung der handelnden Person (#532). */
    protected function lockAccount(User $actor, User $target, string $cause = 'left'): void
    {
        $this->entitled($actor, fn () => app(AccountAdministration::class)->disable($this->requestOf($actor), $target, $cause));
    }

    protected function unlockAccount(User $actor, User $target, bool $lastConfirmed = false): void
    {
        $this->entitled($actor, fn () => app(AccountAdministration::class)->enable($this->requestOf($actor), $target, $lastConfirmed));
    }

    /** Direkter Aufruf ohne Prüfung des Rechts: Lokale Konten haben bei geführter Schule keines. Die Rechte prüfen die Tests über die Seiten. */
    protected function entitled(User $actor, Closure $step): void
    {
        $open = true;
        Gate::before(function (User $user, string $ability) use (&$open, $actor): ?bool {
            return $open && $user->is($actor) && $ability === AccountRights::LOCK ? true : null;
        });
        try {
            $step();
        } finally {
            $open = false;
        }
    }

    /**
     * Anfrage dieser Person mit eben bestätigtem zweitem Faktor, ohne die Anmeldung des Tests zu ändern.
     *
     * @param  array<string, mixed>  $input
     */
    protected function requestOf(User $actor, array $input = []): Request
    {
        $request = Request::create('/admin/benutzer', 'POST', $input);
        $session = new Store('test', new ArraySessionHandler(10));
        $session->put(TwoFactor::SESSION_CONFIRMED, now()->getTimestamp());
        $request->setLaravelSession($session);
        $request->setUserResolver(fn (): User => $actor);

        return $request;
    }
}
