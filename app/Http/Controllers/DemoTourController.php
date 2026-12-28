<?php

namespace App\Http\Controllers;

use App\Demo\DemoTour;
use App\Models\User;
use App\Testing\TestMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Geführter Rundgang in der Demo (#271, KONZEPT-ADMIN AD27): starten, zu einem Schritt gehen (Rolle wechseln und Seite
 * öffnen), Karte ein- und ausklappen, beenden. Rollenwechsel und Sicht der KLP laufen über den bestehenden Testmodus
 * (TestModeController), also mit denselben Prüfungen und Protokolleinträgen. Nur in der Demo-Instanz nach dem Einstieg
 * (Routen hinter «demo», «test-mode» und «auth»).
 */
final class DemoTourController extends Controller
{
    public function start(Request $request): RedirectResponse
    {
        $request->session()->forget(DemoTour::SESSION_COLLAPSED);

        return $this->go($request, 0);
    }

    public function go(Request $request, int $step): RedirectResponse
    {
        $this->ensureAvailable($request);
        $data = DemoTour::step($step);
        if ($data === null) {
            abort(404);
        }
        $request->session()->put(DemoTour::SESSION_KEY, $step);
        $request->session()->forget(DemoTour::SESSION_COLLAPSED);
        $status = 'Rundgang, Schritt '.($step + 1).': '.$data['title'].'.';

        if ($data['persona'] === DemoTour::PERSONA_TEACHER) {
            return $this->teacherView($request, $status);
        }

        $persona = DemoTour::persona($data['persona']);
        if ($persona === null) {
            return redirect('/demo')->with('status', 'Diese Rolle gibt es in dieser Demo nicht. Bitte die Demo neu starten.');
        }
        $user = $request->user();
        if (! $user instanceof User || $user->id !== $persona->id || $this->teacherOpen($request) || TestMode::parentAccessId($request) !== null) {
            // Rollenwechsel über den Testmodus (Prüfung Testperson, neue Sitzungs-ID, Sicherheitsprotokoll)
            app(TestModeController::class)->switch($request, $persona);
        }

        return redirect($data['path'])->with('status', $status);
    }

    /** Karte ein- oder ausklappen (bleibt beim Seitenwechsel). */
    public function toggle(Request $request): RedirectResponse
    {
        $this->ensureAvailable($request);
        $collapsed = $request->session()->get(DemoTour::SESSION_COLLAPSED) === true;
        $request->session()->put(DemoTour::SESSION_COLLAPSED, ! $collapsed);

        return back();
    }

    public function end(Request $request): RedirectResponse
    {
        $this->ensureAvailable($request);
        $request->session()->forget([DemoTour::SESSION_KEY, DemoTour::SESSION_COLLAPSED]);

        return back()->with('status', 'Rundgang beendet. Über «Demo» im Banner starten Sie ihn wieder.');
    }

    /** Sicht der KLP der Beispielklasse öffnen und direkt das Beispielkind mit Entwurf zeigen. */
    private function teacherView(Request $request, string $status): RedirectResponse
    {
        $class = DemoTour::teacherClass();
        if ($class === null) {
            return back()->with('status', 'In dieser Demo gibt es keine offene Klasse für die Sicht der Klassenlehrperson.');
        }
        // Sicht der KLP aus «Test Alle Rollen» öffnen (nicht aus der Primar-Verwaltung des vorherigen Schritts)
        $all = DemoTour::persona(DemoTour::PERSONA_ALL);
        $user = $request->user();
        if ($all !== null && (! $user instanceof User || $user->id !== $all->id)) {
            app(TestModeController::class)->switch($request, $all);
        }
        $response = app(TestModeController::class)->transition($request, $class);
        if (! $this->teacherOpen($request)) {
            return $response;
        }
        $student = DemoTour::teacherStudent($class);

        return redirect($student !== null ? '/uebertritt/kinder/'.$student->id : '/uebertritt/uebersicht')->with('status', $status);
    }

    private function teacherOpen(Request $request): bool
    {
        return is_string($request->session()->get(TestMode::SESSION_TRANSITION));
    }

    private function ensureAvailable(Request $request): void
    {
        if (! DemoTour::available($request)) {
            abort(404);
        }
    }
}
