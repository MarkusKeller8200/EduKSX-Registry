<?php

namespace App\Http\Controllers;

use App\Access\AccountRights;
use App\Access\Ident\IdentLogin;
use App\Access\Ident\IdentRoles;
use App\Auth\TwoFactor;
use App\Demo\DemoMode;
use App\Models\AccessLink;
use App\Models\ParentAccess;
use App\Models\TransitionClass;
use App\Models\TransitionGuardian;
use App\Models\User;
use App\Support\HomeRoute;
use App\Support\Organization;
use App\Testing\TestMode;
use App\Transition\Access\GuestAccesses;
use App\Transition\Access\InvitationService;
use App\Transition\Access\TransitionSession;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Access\ParentSession;
use App\Transition\RoundLock;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\FederatedSessions;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Testmodus (KONZEPT-ADMIN AD23, nur dev): Testperson wechseln, zurück zum eigenen Konto, Sicht der Klassenlehrperson oder der Eltern öffnen,
 * Testpersonen zurücksetzen. Nur für festgelegte Tester:innen (REGISTRY_TEST_MODE_TESTERS) nach echter Anmeldung mit
 * TOTP; Ziel immer eine Testperson der reservierten Domain. Jede Aktion steht im Sicherheitsprotokoll (nur IDs).
 * Die Middleware EnsureTestMode sperrt alles mit 404, wenn der Testmodus aus ist.
 */
final class TestModeController extends Controller
{
    public function switch(Request $request, User $user): RedirectResponse
    {
        $tester = $this->tester($request);
        if (! TestMode::isPersona($user) || ! $user->isActive()) {
            SecurityLog::record('testmode.denied', $tester->organization_id, ['tester_id' => $tester->id, 'target_id' => $user->id], null, new Actor('user', $tester->id));
            abort(404);
        }
        // Schulhaus bzw. Schulgemeinde (#804, Auflage 2177): nur bei der passenden Testperson, sonst weder Änderung noch Wechsel
        $house = $request->input('schulhaus');
        $municipality = $request->input('gemeinde');
        $valid = array_all([$house, $municipality], fn (mixed $id): bool => $id === null || (is_string($id) && Str::isUuid($id)));
        $placed = $valid ? TestMode::place($user, $house, $municipality) : null;
        if ($placed === null) {
            SecurityLog::record('testmode.denied', $tester->organization_id, ['tester_id' => $tester->id, 'target_id' => $user->id], null, new Actor('user', $tester->id));
            abort(404);
        }
        $this->loginAs($request, $user, $tester);
        SecurityLog::record('testmode.switch', $tester->organization_id, ['tester_id' => $tester->id, 'persona_id' => $user->id, 'role' => $user->role] + $placed, null, new Actor('user', $tester->id));

        $target = $this->keepPage($request, $user);

        return redirect($target ?? HomeRoute::for($user))->with('status', 'Testmodus: Sie arbeiten jetzt als «'.$user->name.'»'
            .($target === null && $request->filled('ziel') && $request->input('ziel') !== '/' ? '; die bisherige Seite ist für diese Rolle nicht freigegeben' : '').'.');
    }

    /**
     * Schnellwechsel (Auflage 415): auf der bisherigen Seite bleiben, wenn sie eine eigene Seite der Anwendung ist (Pfad,
     * kein fremder Host, nicht der Testmodus oder der Zugang der KLP) und die Testperson alle Rechte (`can:`) der Route
     * hat. Sonst null: Startseite der Rolle. Rechte prüfen weiterhin die Routen und Controller.
     */
    private function keepPage(Request $request, User $persona): ?string
    {
        $path = $request->input('ziel');
        // Nur druckbares ASCII ohne Backslash, ein führender «/» ohne zweiten (kein fremder Host), keine Punkt-Segmente
        // und keine kodierten Punkte, Schräg- oder Backslashes (geprüfte Route = Ziel), keine Dateien (PDF, CSV …) als Ziel (Auflage 415)
        if (! is_string($path) || strlen($path) > 500
            || preg_match('#^/(?![/\\\\])[\\x21-\\x5b\\x5d-\\x7e]*\\z#', $path) !== 1
            || preg_match('#%(2e|2f|5c)#i', $path) === 1) {
            return null;
        }
        $only = (string) parse_url($path, PHP_URL_PATH);
        if (preg_match('#(^|/)\\.\\.?(/|$)#', $only) === 1 || preg_match('#\\.[a-z0-9]{2,5}$#i', $only) === 1
            || str_starts_with($only, '/testmodus') || str_starts_with($only, '/uebertritt') || str_starts_with($only, '/eltern')) {
            return null;
        }
        try {
            $route = Route::getRoutes()->match(Request::create($only, 'GET'));
        } catch (HttpExceptionInterface) {
            return null;
        }
        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware) || ! str_starts_with($middleware, 'can:')) {
                continue;
            }
            $ability = substr($middleware, 4);
            if (str_contains($ability, ',') || ! AccountRights::has($persona, $ability)) {
                return null;
            }
        }
        if (! in_array('auth', $route->gatherMiddleware(), true)) {
            return null;
        }

        return $path;
    }

    public function back(Request $request): RedirectResponse
    {
        // Demo-Modus (#162): das Demo-Zugangskonto ist kein Arbeitskonto; zurück gibt es dort nicht
        if (DemoMode::enabled()) {
            abort(404);
        }
        $tester = $this->tester($request);
        $this->switchSession($request, $tester);
        $request->session()->forget(TestMode::SESSION_TESTER);
        SecurityLog::record('testmode.return', $tester->organization_id, ['tester_id' => $tester->id], null, new Actor('user', $tester->id));

        return redirect('/verwaltung/einschulungen')->with('status', 'Testmodus: wieder mit dem eigenen Konto.');
    }

    /** Sicht der Klassenlehrperson ohne Mail und Code: bestehender gültiger Zugang der Klasse oder ein neuer ohne Versand. */
    public function transition(Request $request, TransitionClass $class): RedirectResponse
    {
        $tester = $this->tester($request);
        $link = AccessLink::query()->where('transition_class_id', $class->id)
            ->whereNull('revoked_at')->whereNull('locked_at')->latest('created_at')->get()
            ->first(fn (AccessLink $l): bool => InvitationService::usable($l));
        if ($link === null) {
            if (! $class->round->isAccessible()) {
                return back()->with('status', 'Testmodus: Die Einschulung ist nicht offen; die Sicht der Klassenlehrperson ist erst dann möglich.');
            }
            $teacher = $class->teachers()->first();
            if ($teacher === null) {
                return back()->with('status', 'Testmodus: Diese Klasse hat keine Klassenlehrperson.');
            }
            // Testzugang: kein Zugang in eduksx/core, darum lässt er sich nie mit Link und Code öffnen. Token wird nirgends gezeigt, gespeichert oder versendet; läuft nach 4 Stunden ab (Auflage 113)
            $link = AccessLink::query()->create([
                'transition_class_id' => $class->id,
                'transition_teacher_id' => $teacher->id,
                'token_hash' => GuestAccesses::hash(random_bytes(32)),
                'expires_at' => now()->addHours(4),
            ]);
            if (! InvitationService::usable($link)) {
                return back()->with('status', 'Testmodus: Die Einschulung ist nicht offen; die Sicht der Klassenlehrperson ist erst dann möglich.');
            }
        }
        $this->endParents($request);
        TransitionSession::start($request, $link, null);
        // Rückseite erst nach Bestätigung mit dem TOTP der Tester:in (Auflage 113): Code gilt als nicht frisch
        $data = TransitionSession::data($request);
        if ($data !== null) {
            $data['code_at'] = 0;
            $request->session()->put(TransitionSession::KEY, $data);
        }
        $request->session()->put(TestMode::SESSION_TRANSITION, $link->id);
        SecurityLog::record('testmode.transition_access', Organization::id(), ['tester_id' => $tester->id, 'access_link_id' => $link->id, 'class_id' => $class->id], null, new Actor('user', $tester->id));

        return redirect('/uebertritt/uebersicht')->with('status', 'Testmodus: Sicht der Klassenlehrperson der Klasse '.$class->name.'.');
    }

    /**
     * Erziehungsberechtigte einer Klasse zur Wahl (#804, Auflage 2176): erst nach der Wahl der Klasse geladen, damit Kindernamen nicht in den
     * gemeinsamen Angaben jeder Seite stehen. Nur ID und Bezeichnung, kein Stand des Zugangs.
     */
    public function guardians(Request $request, TransitionClass $class): JsonResponse
    {
        $this->tester($request);
        if (! ParentAccessService::enabled() || ! $class->round->isAccessible()) {
            abort(404);
        }
        $guardians = TransitionGuardian::query()
            ->whereIn('transition_student_id', $class->students()->whereNull('not_entering_at')->select('id'))
            ->with('student')->get()
            ->sortBy(fn (TransitionGuardian $g): array => [$g->student->family_name, $g->student->given_name, $g->position])
            ->map(fn (TransitionGuardian $g): array => [
                'id' => $g->id,
                'label' => $g->student->family_name.' '.$g->student->given_name.': '.trim($g->first_name.' '.$g->last_name).' ('.$g->relationship_type->label().')',
            ])->values()->all();

        return response()->json(['guardians' => $guardians])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Sicht einer erziehungsberechtigten Person ohne Mail und Code (#804, Auflagen 2174, 2175). Link, Code und bestätigte Adresse bleiben, wie
     * sie sind: Die Sitzung gilt nur wegen des Merkers ({@see TestMode::parentView()}). Was den Zugang ausschliesst, schliesst auch die Sicht aus.
     */
    public function parents(Request $request, TransitionGuardian $guardian): RedirectResponse
    {
        $tester = $this->tester($request);
        if (! ParentAccessService::enabled()) {
            abort(404);
        }
        $access = ParentAccessService::find($guardian);
        if (! ParentAccessService::viewable($access, $guardian)) {
            SecurityLog::record('testmode.denied', $tester->organization_id, ['tester_id' => $tester->id, 'guardian_id' => $guardian->id], null, new Actor('user', $tester->id));

            return back()->with('status', 'Testmodus: Für diese Person gibt es keinen Elternzugang (ohne E-Mail-Adresse, gesperrt, widerrufen, «kein Elternzugang», «keine Zustellung» oder Einschulung nicht offen).');
        }
        $created = $access === null;
        if ($access === null) {
            $access = DB::transaction(function () use ($guardian): ParentAccess {
                RoundLock::assertAccessible($guardian->student->transition_round_id, 'parent_access');

                return app(ParentAccessService::class)->accessFor($guardian);
            });
        }
        $access->refresh();   // Vorgaben der Datenbank, z. B. session_version
        $request->session()->forget([...TransitionSession::keys(), TestMode::SESSION_TRANSITION, TwoFactor::SESSION_STEP_UP, 'url.intended']);
        Inertia::clearHistory();
        ParentSession::start($request, $access, null);
        $request->session()->regenerateToken();
        $request->session()->put(TestMode::SESSION_PARENT, $access->id);
        SecurityLog::record('testmode.parent_access', Organization::id(), ['tester_id' => $tester->id, 'parent_access_id' => $access->id, 'guardian_id' => $guardian->id, 'created' => $created], null, new Actor('user', $tester->id));

        return redirect('/eltern/uebersicht')->with('status', 'Testmodus: Sicht der Eltern.');
    }

    /** Elternsitzung beenden, bevor eine andere Sicht beginnt (Auflage 2175). */
    private function endParents(Request $request): void
    {
        if ($request->session()->hasAny([ParentSession::KEY, ParentSession::TOKEN, ParentSession::CHALLENGE])) {
            ParentSession::end($request);
        }
    }

    public function reset(Request $request): RedirectResponse
    {
        // In der Demo stellt «Demo neu starten» den Ausgangszustand her; hier gingen die Schulhäuser der Testpersonen verloren
        if (DemoMode::enabled()) {
            abort(404);
        }
        $tester = $this->tester($request);
        TestMode::resetPersonas();
        SecurityLog::record('testmode.reset', $tester->organization_id, ['tester_id' => $tester->id], null, new Actor('user', $tester->id));

        return back()->with('status', 'Testmodus: Testpersonen auf den Ausgangszustand gesetzt.');
    }

    private function tester(Request $request): User
    {
        $tester = TestMode::tester($request);
        if ($tester === null) {
            abort(404);
        }

        return $tester;
    }

    /** Anmelden als Testperson: neue Sitzungs-ID und neues CSRF-Token, 2FA der echten Anmeldung bleibt (Auflage 112). */
    private function loginAs(Request $request, User $persona, User $tester): void
    {
        $this->switchSession($request, $persona);
        $request->session()->put(TestMode::SESSION_TESTER, $tester->id);
    }

    /** Konto wechseln: Sitzung der KLP und der Eltern und Rücksprungadresse weg, Bestätigung (Step-up) nicht übernehmen. */
    private function switchSession(Request $request, User $user): void
    {
        if (IdentRoles::session($request)) {
            // Rollen und Bestätigung aus Ident gelten nie für ein anderes Konto; zurück geht es mit einer neuen Anmeldung dort (#432)
            $mark = $request->session()->get(FederatedSessions::SESSION);
            IdentLogin::forget($request);
            StepUp::forget($request);
            if ($mark !== null) {
                $request->session()->put(FederatedSessions::SESSION, $mark);   // eine Abmeldung bei Ident beendet auch diese Sitzung (#434)
            }
        }
        $this->endParents($request);
        $confirmed = $request->session()->get(TwoFactor::SESSION_CONFIRMED);
        $request->session()->forget([...TransitionSession::keys(), TestMode::SESSION_TRANSITION, TwoFactor::SESSION_STEP_UP, 'url.intended']);
        Auth::guard('web')->login($user);
        $request->session()->regenerate(true);
        $request->session()->regenerateToken();
        // Anmeldung bleibt gültig, gilt aber nicht als frisch: heikle Aktionen verlangen eine neue Bestätigung (Auflage 112)
        $stale = TwoFactor::staleAt();
        $request->session()->put(TwoFactor::SESSION_CONFIRMED, $confirmed !== null ? min((int) $confirmed, $stale) : $stale);
    }
}
