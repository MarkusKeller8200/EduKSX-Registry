<?php

namespace App\Http\Middleware;

use App\Auth\TwoFactor;
use App\Demo\DemoMode;
use App\Demo\DemoSandbox;
use App\Testing\TestMode;
use App\Transition\Parents\Access\ParentSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Spielwiese je Besuch (#240, KONZEPT-ADMIN AD26): im Demo-Modus vor jedem Datenbankzugriff der Web-Gruppe (direkt
 * nach StartSession, Priorität in bootstrap/app.php) die Datenbank auf die Spielwiese dieser Sitzung umstellen. Ohne
 * Spielwiese sind nur Startseite, Einstieg, Interesse-Formular, Info und Hilfe offen; alles andere führt zum Einstieg.
 * Nach der Antwort gilt wieder die Standardverbindung der Instanz.
 */
final class UseDemoSandbox
{
    /** Seiten ohne Spielwiese (öffentlich, ohne Daten der Spielwiese). */
    private const PUBLIC_PATHS = [
        '/', 'demo', 'demo/interesse', 'demo/interesse/*', 'demo/beispieldateien/*', 'info', 'info/*', 'hilfe',
        'versionen', 'datenschutz', 'rechtliches', 'impressum', 'api/docs', 'entwickler', 'ki-hinweise', 'openapi/*', 'up',
    ];

    /** Hinweis, wenn die Spielwiese nicht mehr besteht. */
    public const EXPIRED_MESSAGE = 'Ihre Demo ist abgelaufen; die Eingaben sind gelöscht. Sie können die Demo neu starten.';

    /** Hinweis während des Zurücksetzens. */
    public const RESETTING_MESSAGE = 'Die Demo wird gerade neu vorbereitet; die Eingaben sind gelöscht. Bitte starten Sie sie in einer Minute nochmals.';

    public function handle(Request $request, Closure $next): Response
    {
        if (! DemoMode::enabled() || ! $request->hasSession()) {
            return $next($request);
        }
        try {
            return $this->route($request, $next);
        } finally {
            // auch nach dem Einstieg (DemoController::enter aktiviert die neue Spielwiese selbst)
            DemoSandbox::deactivate();
            DemoSandbox::releaseShared();
        }
    }

    private function route(Request $request, Closure $next): Response
    {
        $stored = $request->session()->get(DemoSandbox::SESSION_KEY);
        // Einstieg (POST /demo) ersetzt die Spielwiese selbst und nimmt die Sperre in DemoSandbox::create
        $entering = $request->isMethod('POST') && $request->is('demo');
        if ($stored !== null && ! $entering && ! DemoSandbox::acquireShared()) {
            // Zurücksetzen läuft: alle Spielwiesen werden gelöscht
            $this->forgetSandbox($request, self::RESETTING_MESSAGE);

            return $this->withoutSandbox($request, $next);
        }
        $id = DemoSandbox::fromSession($request);
        if ($id !== null) {
            try {
                DemoSandbox::activate($id);
            } catch (\RuntimeException) {
                $id = null;
            }
        }
        if ($id !== null) {
            DemoSandbox::touch($id);
            $response = $next($request);
            // Spielwiese während der Anfrage gelöscht (z. B. Neustart in einem anderen Tab): zum Einstieg statt Fehler 500
            if ($response->getStatusCode() >= 500 && ! DemoSandbox::exists($id)) {
                $this->forgetSandbox($request, self::EXPIRED_MESSAGE);

                return $this->toStart($request);
            }

            return $response;
        }

        // Spielwiese abgelaufen (4 Stunden ohne Nutzung, Mitternacht) bzw. unbrauchbare Angabe
        if ($stored !== null) {
            $this->forgetSandbox($request, self::EXPIRED_MESSAGE);
        }

        return $this->withoutSandbox($request, $next);
    }

    private function withoutSandbox(Request $request, Closure $next): Response
    {
        return $request->is(...self::PUBLIC_PATHS) ? $next($request) : $this->toStart($request);
    }

    private function toStart(Request $request): Response
    {
        return $request->expectsJson() && ! $request->header('X-Inertia')
            ? response()->json(['message' => 'Bitte zuerst die Demo starten.'], 401)
            : redirect('/demo');
    }

    /**
     * Spielwiese aus der Sitzung entfernen und abmelden, ohne die Sitzung zu verwerfen: Das CSRF-Token bleibt, damit ein
     * offenes Formular (z. B. «Demo starten») nicht mit 419 scheitert. Die Sitzungs-ID wechselt trotzdem.
     */
    private function forgetSandbox(Request $request, string $message): void
    {
        $guard = Auth::guard('web');
        $keys = [
            DemoSandbox::SESSION_KEY, TestMode::SESSION_TESTER, TestMode::SESSION_TRANSITION,
            TestMode::SESSION_PARENT, ParentSession::KEY, ParentSession::PENDING, ParentSession::CHALLENGE,
            TwoFactor::SESSION_CONFIRMED, TwoFactor::SESSION_STEP_UP, 'url.intended', 'password_hash_web',
        ];
        $keys[] = $guard->getName();
        $guard->forgetUser();
        $session = $request->session();
        $session->forget($keys);
        $session->migrate(true);
        $session->flash('status', $message);
    }
}
