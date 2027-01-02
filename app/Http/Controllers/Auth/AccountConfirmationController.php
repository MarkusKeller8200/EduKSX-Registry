<?php

namespace App\Http\Controllers\Auth;

use App\Access\AccountAdministration;
use App\Access\AccountLog;
use App\Http\Controllers\Controller;
use App\Models\User;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Auth\LoginThrottle;
use EduKSX\Core\Auth\PasswordRules;
use EduKSX\Core\Data\Actor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Direkt angelegtes Konto aktivieren (#593, Auflage 1640): Link aus der Mail (signiert, befristet, an Passwort und Adresse
 * gebunden), Startpasswort und eigenes Passwort in einem Schritt. So öffnet weder das Startpasswort allein (kennt die
 * anlegende Person) noch der Link allein (Tippfehler in der Adresse) das Konto. Der Aufruf der Seite bestätigt nichts.
 */
class AccountConfirmationController extends Controller
{
    public function show(Request $request, string $user): Response
    {
        return Inertia::render('auth/konto-bestaetigen', [
            'account' => $this->account($request, $user)->email,
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, string $user): RedirectResponse
    {
        $account = $this->account($request, $user);
        $data = $request->validate([
            'initial_password' => ['required', 'string', 'max:'.PasswordRules::MAX],
            'password' => ['required', 'string', 'confirmed', 'different:initial_password', PasswordRules::rule(true)],
        ], ['password.different' => 'Bitte ein anderes Passwort als das Startpasswort wählen.']);

        // gleiche Grenzen wie die Anmeldeseite, gemeinsam gezählt (Auflage 1648)
        $wait = LoginThrottle::blockedFor($account->email, $request->ip());
        if ($wait > 0) {
            LocalLogin::log('login.locked', $account->organization_id, new Actor('user', $account->id), ['step' => 'confirm']);

            throw ValidationException::withMessages(['initial_password' => "Zu viele Versuche. Bitte in {$wait} Sekunden nochmals."]);
        }
        if (! Hash::check((string) $data['initial_password'], $account->password)) {
            LoginThrottle::hit($account->email, $request->ip(), $account->id);
            LocalLogin::log('login.failed', $account->organization_id, new Actor('user', $account->id), ['step' => 'confirm']);

            throw ValidationException::withMessages(['initial_password' => 'Das Startpasswort stimmt nicht.']);
        }
        LoginThrottle::clear($account->email, $request->ip());

        DB::transaction(function () use ($request, $user, $data): void {
            $locked = $this->account($request, $user, lock: true);
            $locked->forceFill(['password' => (string) $data['password'], 'email_unconfirmed_since' => null])->save();
            AccountLog::log('account.email_confirmed', $locked->organization_id, new Actor('user', $locked->id), ['user_id' => $locked->id]);
            AccountLog::log('password.set', $locked->organization_id, new Actor('user', $locked->id), ['user_id' => $locked->id]);
        });

        return redirect()->route('login')->with('status', 'Adresse bestätigt und Passwort gesetzt. Bitte melden Sie sich an.');
    }

    /** Gültiger Link zu einem aktiven, noch nicht bestätigten Konto – sonst 403 ohne Hinweis auf das Konto. */
    private function account(Request $request, string $id, bool $lock = false): User
    {
        abort_unless($request->hasValidSignature(), 403, 'Der Link ist abgelaufen oder ungültig.');
        $account = User::query()->personal()->when($lock, fn ($q) => $q->lockForUpdate())->find($id);
        if (! $account instanceof User || ! $account->mayConfirm() || ! $account->isUnconfirmed()
            || ! hash_equals(AccountAdministration::passwordVersion($account), (string) $request->query('v'))) {
            abort(403, 'Der Link ist abgelaufen oder ungültig.');
        }

        return $account;
    }
}
