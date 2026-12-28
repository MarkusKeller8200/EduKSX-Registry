<?php

namespace App\Http\Controllers\Auth;

use App\Access\AccountAdministration;
use App\Access\AccountLog;
use App\Http\Controllers\Controller;
use App\Models\User;
use EduKSX\Core\Auth\PasswordRules;
use EduKSX\Core\Data\Actor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Passwort über den Link aus der Einladung setzen (#43): signiert, befristet (AccountAdministration::invitationHours) und an
 * das bisherige Passwort gebunden – nach dem Setzen ist der Link ungültig. Danach Anmeldung mit Einrichtung des
 * zweiten Faktors. Kopfzeilen no-store, noindex, no-referrer (Link im Verlauf bzw. Referrer).
 */
class PasswordSetupController extends Controller
{
    public function show(Request $request, string $user): Response
    {
        $account = $this->account($request, $user);

        return Inertia::render('auth/passwort-setzen', [
            'account' => $account->email,
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, string $user): RedirectResponse
    {
        $this->account($request, $user);
        $data = $request->validate([
            'password' => ['required', 'string', 'confirmed', PasswordRules::rule(true)],
        ]);
        DB::transaction(function () use ($request, $user, $data): void {
            // gesperrt neu geprüft: Die Administration kann die Adresse gleichzeitig nochmals ändern
            $account = $this->account($request, $user, lock: true);
            $confirmed = $account->isUnconfirmed();   // nach einer Adressänderung (#593): Der Link belegt die neue Adresse
            $account->forceFill(['password' => (string) $data['password'], 'email_unconfirmed_since' => null, 'confirmed_email' => null])->save();
            if ($confirmed) {
                AccountLog::log('account.email_confirmed', $account->organization_id, new Actor('user', $account->id), ['user_id' => $account->id]);
            }
            AccountLog::log('password.set', $account->organization_id, new Actor('user', $account->id), ['user_id' => $account->id]);
        });

        return redirect()->route('login')->with('status', 'Passwort gesetzt. Bitte melden Sie sich an.');
    }

    /** Gültiger, noch nicht benutzter Link zu einem aktiven Konto – sonst 403 ohne Hinweis auf das Konto. */
    private function account(Request $request, string $id, bool $lock = false): User
    {
        abort_unless($request->hasValidSignature(), 403, 'Der Link ist abgelaufen oder ungültig.');
        $account = User::query()->personal()->when($lock, fn ($q) => $q->lockForUpdate())->find($id);
        if (! $account instanceof User || ! $account->mayConfirm() || $account->isIdentOnly()) {
            abort(403, 'Der Link ist abgelaufen oder ungültig.');
        }
        abort_unless(hash_equals(AccountAdministration::passwordVersion($account), (string) $request->query('v')), 403, 'Der Link wurde schon benutzt.');

        return $account;
    }
}
