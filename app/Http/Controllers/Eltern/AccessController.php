<?php

namespace App\Http\Controllers\Eltern;

use App\Http\Controllers\Controller;
use App\Support\RegistrySettings;
use App\Transition\Parents\Access\EmailConfirmations;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Access\ParentCode;
use App\Transition\Parents\Access\ParentOneTimeCode;
use App\Transition\Parents\Access\ParentSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Elternzugang ohne Konto (#224 E1a/E1b, Entscheid U55): Adresse bestätigen, Link aus der Mail übernehmen, Code
 * vom Brief eingeben, danach den Einmalcode aus der Mail (#322, RO21 b), abmelden. Tokens stehen nur im URL-Fragment; die Seite übergibt sie per POST und entfernt sie aus der
 * Adresse (Auflage 734). Die Code-Seite zeigt keine Personendaten und sieht für gültige und ungültige Links gleich
 * aus; alle Fehler beim Anmelden ergeben dieselbe Meldung (Auflage 735). Alle Adressen nur mit eingeschaltetem
 * Elternzugang (Middleware EnsureParentAccessEnabled, sonst 404).
 */
class AccessController extends Controller
{
    /** Eine Meldung für alle Fehlerfälle (ui-designer, Auflage 735) */
    public const FAILED = 'Das hat nicht geklappt. Der Code passt nicht, oder der Zugang gilt nicht mehr. Bitte prüfen Sie den Code und versuchen Sie es nochmals. Hilfe erhalten Sie bei der Klassenlehrperson, nach dem Übertritt bei der Sekundarschule.';

    /** Eine Meldung für alle Fehlerfälle in Schritt 2 (#322) */
    public const ONE_TIME_FAILED = 'Das hat nicht geklappt. Der Code passt nicht oder gilt nicht mehr. Bitte prüfen Sie den Code aus der E-Mail. Sie können auch einen neuen Code anfordern.';

    /** Eine Antwort für jeden Link (#745) */
    public const REQUESTED = 'Falls der Link gilt und die Anmeldung ohne Brief für Sie eingerichtet ist, ist ein Code per E-Mail unterwegs.';

    public const CONFIRM_FAILED = 'Das hat nicht geklappt. Der Link gilt nicht mehr. Bitte wenden Sie sich an die Klassenlehrperson.';

    /** Bestätigungsseite: das Token liest die Seite aus dem Fragment; bestätigt wird erst per Knopf. */
    public function address(): Response
    {
        return Inertia::render('eltern/adresse', ['contact' => RegistrySettings::contact()]);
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
        // Schritt 1 bestanden: noch keine Sitzung, erst ein Einmalcode an die bestätigte Adresse (#322, RO21 b)
        try {
            $challenge = $accesses->issueOneTimeCode($access);
        } catch (ValidationException $e) {
            // eben erst gesendet und in dieser Sitzung noch einlösbar: weiter zur Eingabe statt zurück auf Anfang
            $issued = ParentSession::pendingChallenge($request);
            if ($issued === null || ! ParentAccessService::awaitsOneTimeCode($access, $issued['challenge'])) {
                throw $e;
            }

            return redirect('/eltern/einmalcode')->with('status', 'Der Code ist schon unterwegs. Bitte geben Sie den Code aus der letzten E-Mail ein.');
        }
        ParentSession::challenge($request, $challenge, ParentAccessService::maskedAddress(trim((string) $access->guardian->email)));

        return redirect('/eltern/einmalcode');
    }

    /**
     * Code per E-Mail anfordern (#745), ohne Brief. Antwort und Aufwand sind für jeden Link gleich: Ob ein Code ausgeht, entscheidet erst
     * der Auftrag. Eben erst angefordert: Die Bestätigung der Sitzung bleibt, damit der Code aus der letzten E-Mail noch passt.
     */
    public function requestCode(Request $request): RedirectResponse
    {
        abort_unless(LoginWithoutLetter::allowed(), 404);
        $pending = ParentSession::pendingHash($request);
        if ($pending === null) {
            throw ValidationException::withMessages(['code' => 'Bitte öffnen Sie zuerst den Link aus der E-Mail.']);
        }
        if (! ParentSession::challengedWithin($request, LoginWithoutLetter::KEEP_SECONDS)) {
            ParentSession::challenge($request, LoginWithoutLetter::request($pending), '', keep: true);
        }

        return redirect('/eltern/einmalcode')->with('status', self::REQUESTED);
    }

    /** Schritt 2: Eingabe des Einmalcodes; ohne gültigen Schritt 1 zurück zur Code-Seite. */
    public function oneTimeCode(Request $request): Response|RedirectResponse
    {
        $pending = ParentSession::pendingChallenge($request);
        if ($pending === null) {
            return redirect('/eltern/code');
        }

        return Inertia::render('eltern/einmalcode', [
            'maskedEmail' => $pending['masked'],
            'minutes' => ParentOneTimeCode::minutes(),
            'withoutLetter' => LoginWithoutLetter::allowed(),
        ]);
    }

    public function redeem(Request $request, ParentAccessService $accesses): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:30']], ['code.required' => 'Bitte geben Sie den Code aus der E-Mail ein.']);
        $code = ParentOneTimeCode::normalize((string) $data['code']);
        if ($code === null) {
            // Tippfehler (Länge, Zeichen): zählt nicht als Versuch
            throw ValidationException::withMessages(['code' => 'Bitte prüfen Sie den Code. Er hat 8 Zeichen, zum Beispiel ABCD EFGH.']);
        }
        // ohne Schritt 1 dieselbe Antwort und derselbe Aufwand wie mit falschem Code (Auflage 6)
        $access = $accesses->redeemOneTimeCode(ParentSession::pendingHash($request), ParentSession::challenges($request), $code);
        if ($access === null) {
            throw ValidationException::withMessages(['code' => self::ONE_TIME_FAILED]);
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
        return Inertia::render('eltern/abgemeldet', ['withoutLetter' => LoginWithoutLetter::allowed()]);
    }

    private function codePage(Request $request): Response
    {
        return Inertia::render('eltern/code', [
            'pending' => ParentSession::pendingHash($request) !== null,
            'signedIn' => ParentSession::data($request) !== null,
            // nur nach dem Systemschalter, nie nach dem Zugang (#745)
            'withoutLetter' => LoginWithoutLetter::allowed(),
            'contact' => RegistrySettings::contact(),
        ]);
    }
}
