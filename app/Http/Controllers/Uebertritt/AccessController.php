<?php

namespace App\Http\Controllers\Uebertritt;

use App\Auth\TwoFactor;
use App\Http\Controllers\Controller;
use App\Http\Middleware\TransitionTeacherAccount;
use App\Models\AccessLink;
use App\Models\User;
use App\Support\RegistrySettings;
use App\Testing\TestMode;
use App\Transition\Access\GuestAccesses;
use App\Transition\Access\InvitationService;
use App\Transition\Access\OneTimeCodes;
use App\Transition\Access\TransitionSession;
use EduKSX\Core\Access\GuestSession;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Zugang der Primar-Klassenlehrperson ohne Konto (U2, Stories C2, Konzept §3): Link mit Token im URL-Fragment, die Seite
 * übergibt es per POST und entfernt es aus der Adresse; Code erst auf Knopfdruck; vor dem Code keine Personendaten.
 * Meldungen bleiben generisch und verraten nicht, warum ein Link ungültig ist.
 */
class AccessController extends Controller
{
    private const INVALID = 'Dieser Link ist nicht mehr gültig. Bitte melden Sie sich bei der Verwaltung der Sekundarschule.';

    private const SESSION_ENDED = 'Ihre Sitzung ist beendet. Bitte öffnen Sie den Link aus der E-Mail erneut und fordern Sie einen Code an.';

    /**
     * Immer ausliefern, nie serverseitig umleiten: sonst bliebe ein Token im URL-Fragment in Adresszeile und Verlauf.
     * Die Seite entfernt das Fragment und leitet bei laufender Sitzung ohne Token selbst weiter.
     */
    public function start(Request $request): Response
    {
        return Inertia::render('uebertritt/start', [
            'contact' => RegistrySettings::contact(),
            'signedIn' => TransitionSession::data($request) !== null,
        ]);
    }

    /** Token aus dem URL-Fragment prüfen (POST, nie in der Adresse). */
    public function invitation(Request $request): RedirectResponse
    {
        $this->limit($request, 'invitation', 20);
        $data = $request->validate(['token' => ['required', 'string', 'max:100']]);
        $link = InvitationService::findActive((string) $data['token']);
        if ($link === null || $link->locked_at !== null) {
            throw ValidationException::withMessages(['token' => self::INVALID]);
        }
        $current = TransitionSession::data($request);
        if ($current !== null && $current['link_id'] === $link->id) {
            return redirect('/uebertritt/uebersicht');
        }
        if ($current !== null) {
            // anderer gültiger Link: laufende Sitzung beenden, neu mit Code anmelden
            TransitionSession::end($request);
        }
        TransitionSession::pending($request, $link, (string) $data['token']);

        return redirect('/uebertritt/code');
    }

    /** Code anfordern bzw. eingeben; auch für den Step-up zur Rückseite. */
    public function code(Request $request): Response|RedirectResponse
    {
        $stepUp = TransitionSession::data($request) !== null;
        $link = $this->currentOrPending($request);
        if ($link === null) {
            return redirect('/uebertritt')->with('status', $stepUp ? self::SESSION_ENDED : self::INVALID);
        }

        return Inertia::render('uebertritt/code', [
            'stepUp' => $stepUp,
            'className' => $link->transitionClass->name,
            'schoolName' => $link->transitionClass->school->name,
            'contact' => RegistrySettings::contact(),
            'maskedEmail' => self::mask($link->teacher->email),
            'minutes' => OneTimeCodes::minutes(),
        ]);
    }

    public function sendCode(Request $request, OneTimeCodes $codes): RedirectResponse|JsonResponse
    {
        $session = TransitionSession::data($request);
        if (self::windowTooLate($request)) {
            return self::ended($request, 'Ihre Sitzung ist abgelaufen. Für die Beilage «Fördermassnahmen» melden Sie sich bitte neu an (Link aus der E-Mail öffnen).');
        }
        $link = $this->currentOrPending($request);
        if ($link === null) {
            return self::ended($request, $session !== null ? self::SESSION_ENDED : self::INVALID);
        }
        if ($session !== null) {
            $result = $session['guest'] !== null ? $codes->sendStep($link, $session['guest']) : OneTimeCodes::TOO_SOON;
        } else {
            ['result' => $result, 'challenge' => $challenge] = $codes->send($link, (string) TransitionSession::pendingToken($request));
            if ($challenge !== null) {
                TransitionSession::challenge($request, $challenge);
            }
        }
        $problem = match ($result) {
            OneTimeCodes::TOO_SOON => 'Ein Code ist schon unterwegs. Bitte warten Sie eine Minute, bevor Sie einen neuen anfordern.',
            OneTimeCodes::DAILY_LIMIT => 'Heute wurden zu viele Codes angefordert. Bitte versuchen Sie es morgen wieder oder melden Sie sich bei der Verwaltung.',
            default => null,
        };
        if ($problem !== null) {
            throw ValidationException::withMessages(['code' => $problem]);
        }
        $sent = 'Der Code ist an Ihre E-Mail-Adresse unterwegs.';

        return self::inWindow($request) ? response()->json(['message' => $sent]) : back()->with('status', $sent);
    }

    public function verify(Request $request, OneTimeCodes $codes): RedirectResponse|JsonResponse|HttpResponse
    {
        $this->limit($request, 'verify', 10);
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $session = TransitionSession::data($request);
        $stepUp = $session !== null;
        if (self::windowTooLate($request)) {
            return self::ended($request, 'Ihre Sitzung ist abgelaufen. Für die Beilage «Fördermassnahmen» melden Sie sich bitte neu an (Link aus der E-Mail öffnen).');
        }
        $link = $this->currentOrPending($request);
        if ($link === null) {
            return self::ended($request, $session !== null ? self::SESSION_ENDED : self::INVALID);
        }
        // nur für den Zugang, den der Testmodus geöffnet hat
        $tester = $request->session()->get(TestMode::SESSION_TRANSITION) === $link->id ? TestMode::tester($request) : null;
        $result = match (true) {
            $tester !== null =>
            // Testmodus (KONZEPT-ADMIN AD23, Auflage 113): Bestätigung mit dem TOTP der Tester:in statt Code per Mail
            app(TwoFactor::class)->check($tester, (string) $data['code']) ? OneTimeCodes::OK : OneTimeCodes::WRONG,
            $session !== null => $codes->confirm($link, (string) $session['guest'], (string) $data['code']),
            default => $codes->verify($link, (string) TransitionSession::pendingToken($request), (string) $data['code'], TransitionSession::pendingChallenge($request)),
        };
        if ($result === OneTimeCodes::LOCKED) {
            TransitionSession::end($request);

            return self::ended($request, 'Zu viele falsche Codes. Der Zugang ist gesperrt. Bitte melden Sie sich bei der Verwaltung der Sekundarschule.');
        }
        $guest = $result instanceof GuestSession ? $result : null;
        if ($guest === null && ! ($stepUp && $result === OneTimeCodes::OK)) {
            throw ValidationException::withMessages(['code' => 'Der Code stimmt nicht oder ist abgelaufen. Prüfen Sie die Zeichen oder fordern Sie einen neuen Code an.']);
        }
        // Nur Fehlversuche zählen: Im Netz einer Schule melden sich mehrere Lehrpersonen über dieselbe IP-Adresse an
        RateLimiter::decrement(self::limitKey($request, 'verify'), 60);
        if ($stepUp) {
            TransitionSession::refreshCode($request);
            if (self::inWindow($request)) {
                return response()->noContent();
            }

            return redirect()->intended('/uebertritt/uebersicht');
        }
        TransitionSession::start($request, $link, $guest);
        SecurityLog::record('login.succeeded', $link->organization_id, ['access_link_id' => $link->id, 'area' => 'transition'], null, new Actor('access_link', $link->id));

        return redirect('/uebertritt/uebersicht');
    }

    public function logout(Request $request): RedirectResponse
    {
        TransitionSession::end($request);
        $user = $request->user();
        if ($user instanceof User && $user->isTransitionTeacher()) {
            TransitionTeacherAccount::end($request);   // auch das Konto über EduKSX-Ident in derselben Sitzung (#510)
        }

        return redirect('/uebertritt')->with('status', 'Sie sind abgemeldet.');
    }

    /** «m…@schule-beispiel.ch» */
    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'…@'.$domain;
    }

    /** Aus dem Fenster über der Rückseite (#584): Antwort als JSON, die Seite mit den Eingaben bleibt stehen. */
    private static function inWindow(Request $request): bool
    {
        return $request->expectsJson() && ! $request->header('X-Inertia');
    }

    /** Fenster über der Rückseite: nach Leerlauf oder Höchstdauer hilft kein Code mehr, nur die neue Anmeldung (Auflage 1601). */
    private static function windowTooLate(Request $request): bool
    {
        return self::inWindow($request) && (TransitionSession::expired($request) || TransitionSession::specialNeedsSessionExpired($request));
    }

    /** Der Zugang gilt nicht mehr: zur Startseite; aus dem Fenster führt der Browser dorthin und zeigt dort die Meldung. */
    private static function ended(Request $request, string $message): RedirectResponse|JsonResponse
    {
        if (! self::inWindow($request)) {
            return redirect('/uebertritt')->with('status', $message);
        }
        TransitionSession::end($request);
        $request->session()->flash('status', $message);

        return response()->json(['message' => $message], 401);
    }

    private function currentOrPending(Request $request): ?AccessLink
    {
        $data = TransitionSession::data($request);
        if ($data !== null) {
            $link = AccessLink::query()->find($data['link_id']);

            // endet die Sitzung im Core (Leerlauf, Sperre), hilft kein neuer Code: neu anmelden
            if ($link !== null && InvitationService::open($link) && (GuestAccesses::session($data['guest'], $link) !== null || TestMode::teacherView($request, $link))) {
                return $link;
            }
            TransitionSession::end($request);

            return null;
        }

        return TransitionSession::pendingLink($request);
    }

    private function limit(Request $request, string $name, int $perMinute): void
    {
        $key = self::limitKey($request, $name);
        if (RateLimiter::tooManyAttempts($key, $perMinute)) {
            throw ValidationException::withMessages(['code' => 'Zu viele Versuche. Bitte warten Sie eine Minute.']);
        }
        RateLimiter::hit($key, 60);
    }

    private static function limitKey(Request $request, string $name): string
    {
        return 'registry-transition-'.$name.':'.$request->ip();
    }
}
