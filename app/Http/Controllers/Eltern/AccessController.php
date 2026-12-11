<?php

namespace App\Http\Controllers\Eltern;

use App\Http\Controllers\Controller;
use App\Transition\Parents\Access\EmailConfirmations;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Access\ParentCode;
use App\Transition\Parents\Access\ParentSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Elternzugang ohne Konto (#224 E1a/E1b, Entscheid U55): Adresse bestätigen, Link aus der Mail übernehmen, Code
 * eingeben, abmelden. Tokens stehen nur im URL-Fragment; die Seite übergibt sie per POST und entfernt sie aus der
 * Adresse (Auflage 734). Die Code-Seite zeigt keine Personendaten und sieht für gültige und ungültige Links gleich
 * aus; alle Fehler beim Anmelden ergeben dieselbe Meldung (Auflage 735). Alle Adressen nur mit eingeschaltetem
 * Elternzugang (Middleware EnsureParentAccessEnabled, sonst 404).
 */
class AccessController extends Controller
{
    /** Eine Meldung für alle Fehlerfälle (ui-designer, Auflage 735) */
    public const FAILED = 'Das hat nicht geklappt. Der Code passt nicht, oder der Zugang gilt nicht mehr. Bitte prüfen Sie den Code und versuchen Sie es nochmals. Hilfe erhalten Sie bei der Klassenlehrperson.';

    public const CONFIRM_FAILED = 'Das hat nicht geklappt. Der Link gilt nicht mehr. Bitte wenden Sie sich an die Klassenlehrperson.';

    /** Bestätigungsseite: das Token liest die Seite aus dem Fragment; bestätigt wird erst per Knopf. */
    public function address(): Response
    {
        return Inertia::render('eltern/adresse');
    }

    public function confirmAddress(Request $request, EmailConfirmations $confirmations): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:100']]);
        if (! $confirmations->confirm((string) $data['token'])) {
            return redirect('/eltern/adresse')->withErrors(['token' => self::CONFIRM_FAILED]);
        }

        return redirect('/eltern/adresse')->with('status', 'Vielen Dank. Ihre E-Mail-Adresse ist bestätigt. Sie können diese Seite schliessen.');
    }

    /**
     * Einstieg über den Link: immer ausliefern, nie serverseitig umleiten (sonst bliebe ein Token im Fragment in
     * Adresszeile und Verlauf). Die Seite postet das Token und entfernt es.
     */
    public function start(Request $request): Response
    {
        return $this->codePage($request);
    }

    /** Token aus dem Fragment übernehmen: nur der Hash in die Sitzung, ungeprüft (gleich für gültig und ungültig). */
    public function link(Request $request): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:100']]);
        if (ParentSession::data($request) !== null) {
            // neuer Link in laufender Sitzung: abmelden, neu mit Code anmelden
            ParentSession::end($request);
        }
        ParentSession::pending($request, (string) $data['token']);

        return redirect('/eltern/code');
    }

    public function code(Request $request): Response
    {
        return $this->codePage($request);
    }

    public function verify(Request $request, ParentAccessService $accesses): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:30']], ['code.required' => 'Bitte geben Sie den Code vom Brief ein.']);
        $code = ParentCode::normalize((string) $data['code']);
        if ($code === null) {
            // Tippfehler (Länge, Zeichen, Prüfzeichen): zählt nicht als Versuch und verrät nichts über einen Zugang
            throw ValidationException::withMessages(['code' => 'Bitte prüfen Sie den Code. Er hat 11 Zeichen, zum Beispiel ABCDE-FGHJK-M.']);
        }
        $pending = ParentSession::pendingHash($request);
        if ($pending === null) {
            throw ValidationException::withMessages(['code' => 'Bitte öffnen Sie zuerst den Link aus der E-Mail und geben Sie dann den Code ein.']);
        }
        $access = $accesses->verify($pending, $code);
        if ($access === null) {
            throw ValidationException::withMessages(['code' => self::FAILED]);
        }
        ParentSession::start($request, $access);

        return redirect('/eltern/uebersicht');
    }

    public function logout(Request $request): RedirectResponse
    {
        ParentSession::end($request);

        return redirect('/eltern/abgemeldet')->with('status', 'Sie sind abgemeldet.');
    }

    public function signedOut(): Response
    {
        return Inertia::render('eltern/abgemeldet');
    }

    private function codePage(Request $request): Response
    {
        return Inertia::render('eltern/code', [
            'pending' => ParentSession::pendingHash($request) !== null,
            'signedIn' => ParentSession::data($request) !== null,
        ]);
    }
}
