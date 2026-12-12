<?php

namespace App\Http\Middleware;

use App\Demo\DemoMode;
use App\Demo\DemoSandbox;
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
        'rechtliches', 'openapi/*', 'up',
    ];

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
        }
    }

    private function route(Request $request, Closure $next): Response
    {
        $stored = $request->session()->get(DemoSandbox::SESSION_KEY);
        $id = DemoSandbox::fromSession($request);
        if ($id !== null) {
            DemoSandbox::activate($id);
            DemoSandbox::touch($id);

            return $next($request);
        }

        // Spielwiese abgelaufen (4 Stunden ohne Nutzung, Mitternacht) bzw. unbrauchbare Angabe: Sitzung leeren
        if ($stored !== null) {
            Auth::guard('web')->forgetUser();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->flash('status', 'Ihre Demo ist abgelaufen; die Eingaben sind gelöscht. Sie können die Demo neu starten.');
        }
        if ($request->is(...self::PUBLIC_PATHS)) {
            return $next($request);
        }

        return $request->expectsJson() && ! $request->header('X-Inertia')
            ? response()->json(['message' => 'Bitte zuerst die Demo starten.'], 401)
            : redirect('/demo');
    }
}
