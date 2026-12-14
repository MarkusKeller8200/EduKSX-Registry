<?php

namespace App\Http\Controllers\Uebertritt;

use App\Auth\TwoFactor;
use App\Http\Controllers\Controller;
use App\Models\AccessLink;
use App\Support\RegistrySettings;
use App\Testing\TestMode;
use App\Transition\Access\InvitationService;
use App\Transition\Access\OneTimeCodes;
use App\Transition\Access\TransitionSession;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            return redirect('/uebertritt/klasse');
        }
        if ($current !== null) {
            // anderer gültiger Link: laufende Sitzung beenden, neu mit Code anmelden
            TransitionSession::end($request);
        }
        TransitionSession::pending($request, $link);

        return redirect('/uebertritt/code');
    }

    /** Code anfordern bzw. eingeben; auch für den Step-up zur Rückseite. */
    public function code(Request $request): Response|RedirectResponse
    {
        $stepUp = TransitionSession::data($request) !== null;
        $link = $this->currentOrPending($request);
        if ($link === null) {
            return redirect('/uebertritt')->with('status', self::INVALID);
        }

        return Inertia::render('uebertritt/code', [
            'stepUp' => $stepUp,
            'className' => $link->transitionClass->name,
            'schoolName' => $link->transitionClass->school->name,
            'maskedEmail' => self::mask($link->teacher->email),
            'minutes' => (int) config('registry.access.code_minutes', 10),
        ]);
    }

    public function sendCode(Request $request, OneTimeCodes $codes): RedirectResponse
    {
        $link = $this->currentOrPending($request);
        if ($link === null) {
            return redirect('/uebertritt')->with('status', self::INVALID);
        }
        $result = $codes->send($link);

        return match ($result) {
            OneTimeCodes::TOO_SOON => back()->withErrors(['code' => 'Ein Code ist schon unterwegs. Bitte warten Sie eine Minute, bevor Sie einen neuen anfordern.']),
            OneTimeCodes::DAILY_LIMIT => back()->withErrors(['code' => 'Heute wurden zu viele Codes angefordert. Bitte versuchen Sie es morgen wieder oder melden Sie sich bei der Verwaltung.']),
            default => back()->with('status', 'Der Code ist an Ihre E-Mail-Adresse unterwegs.'),
        };
    }

    public function verify(Request $request, OneTimeCodes $codes): RedirectResponse
    {
        $this->limit($request, 'verify', 10);
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $stepUp = TransitionSession::data($request) !== null;
        $link = $this->currentOrPending($request);
        if ($link === null) {
            return redirect('/uebertritt')->with('status', self::INVALID);
        }
        // nur für den Zugang, den der Testmodus geöffnet hat
        $tester = $request->session()->get(TestMode::SESSION_TRANSITION) === $link->id ? TestMode::tester($request) : null;
        $result = $tester !== null
            // Testmodus (KONZEPT-ADMIN AD23, Auflage 113): Bestätigung mit dem TOTP der Tester:in statt Code per Mail
            ? (app(TwoFactor::class)->check($tester, (string) $data['code']) ? OneTimeCodes::OK : OneTimeCodes::WRONG)
            : $codes->verify($link, (string) $data['code']);
        if ($result === OneTimeCodes::LOCKED) {
            TransitionSession::end($request);

            return redirect('/uebertritt')->with('status', 'Zu viele falsche Codes. Der Zugang ist gesperrt. Bitte melden Sie sich bei der Verwaltung der Sekundarschule.');
        }
        if ($result !== OneTimeCodes::OK) {
            throw ValidationException::withMessages(['code' => 'Der Code stimmt nicht oder ist abgelaufen. Prüfen Sie die Ziffern oder fordern Sie einen neuen Code an.']);
        }
        if ($stepUp) {
            TransitionSession::refreshCode($request);

            return redirect()->intended('/uebertritt/klasse');
        }
        TransitionSession::start($request, $link);
        SecurityLog::record('login.succeeded', $link->organization_id, ['access_link_id' => $link->id, 'area' => 'transition'], null, new Actor('access_link', $link->id));

        return redirect('/uebertritt/klasse');
    }

    public function logout(Request $request): RedirectResponse
    {
        TransitionSession::end($request);

        return redirect('/uebertritt')->with('status', 'Sie sind abgemeldet.');
    }

    /** «m…@schule-beispiel.ch» */
    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'…@'.$domain;
    }

    private function currentOrPending(Request $request): ?AccessLink
    {
        $data = TransitionSession::data($request);
        if ($data !== null) {
            $link = AccessLink::query()->find($data['link_id']);

            return $link !== null && InvitationService::usable($link) && $link->locked_at === null ? $link : null;
        }

        return TransitionSession::pendingLink($request);
    }

    private function limit(Request $request, string $name, int $perMinute): void
    {
        $key = 'registry-transition-'.$name.':'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, $perMinute)) {
            throw ValidationException::withMessages(['code' => 'Zu viele Versuche. Bitte warten Sie eine Minute.']);
        }
        RateLimiter::hit($key, 60);
    }
}
