<?php

namespace App\Http\Middleware;

use App\Access\AccountAdministration;
use App\Support\MailHostGuard;
use App\Support\MailRoutes;
use App\Support\MailRouting;
use App\Support\Organization;
use Closure;
use EduKSX\Core\Http\Problem;
use EduKSX\Core\Http\ProblemException;
use EduKSX\Core\Mail\MailConnection;
use EduKSX\Core\Mail\MailConnections;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Regeln von registry um die Endpunkte des E-Mail-Versands von eduksx/core (#107, #108; Controller
 * `MailConnectionController`, Routen `admin.mail.*`):
 *
 * - Vorher: Absender, Antwortadresse und Empfänger der Testmail nur aus den erlaubten Domains
 *   (registry.accounts.allowed_domains, leer = alle; Auflage 283); SMTP-Server ohne interne Adressen und nur mit den
 *   Ports 25, 465, 587, 2525 (`MailHostGuard`, Auflage 284) – beim Speichern und vor jeder Testmail; Anbieter «log»
 *   nur in local, staging (dev) und testing (Auflage 290). Verstösse: 422 mit `message` und `errors` wie die
 *   Validierung von Laravel. Testmail bei über die Umgebung gesperrtem Versand: 409.
 * - Danach `MailRouting::refresh()`: Core übernimmt die Verbindungen nach jeder Änderung neu; eine ungeprüfte
 *   Standard-Verbindung versendet trotzdem nicht.
 * - Nachher: Eintrag im Sicherheitsprotokoll `mail.connection_*` nur mit ID der Verbindung, Anbieter und Ergebnis –
 *   nie Adressen, Server, Benutzer oder Zugangsdaten (Auflage 282). Nach jeder erfolgreichen Änderung
 *   `queue:restart` (auch nach einer erfolgreichen Testmail, die die Standard-Verbindung freischaltet), damit die
 *   Worker die Verbindungen neu übernehmen (Core übernimmt sie einmal je Prozess).
 */
final class MailConnectionAudit
{
    /** Umgebungen, in denen der Anbieter «log» (ganze Mail ins Server-Log) erlaubt ist: lokal, dev (staging), Tests. */
    public const LOG_ENVIRONMENTS = ['local', 'staging', 'testing'];

    /** Routenname → Aktion im Sicherheitsprotokoll. */
    private const ACTIONS = [
        'admin.mail.store' => 'created',
        'admin.mail.update' => 'updated',
        'admin.mail.destroy' => 'deleted',
        'admin.mail.default' => 'default_changed',
        'admin.mail.active' => 'activation_changed',
        'admin.mail.test' => 'tested',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $action = self::ACTIONS[(string) $request->route()?->getName()] ?? null;
        if ($action === null) {
            return $next($request);
        }
        // Testmail bei gesperrtem Versand (Umgebung): wie die Änderungen in Core abweisen (409), nichts senden
        if ($action === 'tested' && MailConnections::locked()) {
            return Problem::fromThrowable(ProblemException::common(409, 'conflict', 'Der Versand ist auf dem Server über die Umgebung eingestellt und hier gesperrt.'), $request);
        }
        $id = $request->route('connection');
        $existing = is_string($id) ? MailConnection::query()->find($id) : null;

        $errors = $action === 'tested' ? $this->checkTest($request, $existing) : $this->checkInput($request, $action, $existing);
        if ($errors !== []) {
            SecurityLog::record('mail.connection_rejected', Organization::id(), [
                'action' => $action,
                'connection' => $existing?->id,
                'fields' => array_keys($errors),
            ]);

            return new JsonResponse([
                'message' => (string) array_values($errors)[0],
                'errors' => array_map(fn (string $message): array => [$message], $errors),
            ], 422);
        }

        $response = $next($request);
        // Core übernimmt die Verbindungen nach jeder Änderung neu: ungeprüfte Standard-Verbindung nicht verwenden
        MailRouting::refresh();
        $ok = $response->isSuccessful();
        if (! $ok && $action !== 'tested') {
            return $response;
        }

        $connection = $existing;
        if ($action === 'created' && $response instanceof JsonResponse) {
            $created = $response->getData(true);
            $connection = is_array($created) && is_string($created['id'] ?? null) ? MailConnection::query()->find($created['id']) : null;
        } elseif ($connection !== null && $action !== 'deleted') {
            $connection->refresh();
        }
        $details = ['connection' => $connection->id ?? (is_string($id) ? $id : null), 'provider' => $connection?->provider];
        if ($action === 'activation_changed') {
            $details['active'] = $request->boolean('active');
        }
        if ($action === 'tested') {
            $details['result'] = $ok ? 'ok' : 'failed';
            $details['status'] = $response->getStatusCode();
        }
        SecurityLog::record('mail.connection_'.$action, Organization::id(), $details);
        // Gelöschte Verbindung aus dem Versand nach Mailart nehmen (#131, Auflage 553)
        if ($ok && $action === 'deleted' && is_string($details['connection'])) {
            MailRoutes::forget($details['connection'], (string) $request->user()?->getAuthIdentifier());
        }

        // auch nach einer erfolgreichen Testmail: «geprüft» schaltet die Standard-Verbindung für den Versand frei
        if ($ok) {
            $this->restartWorkers();
        }

        return $response;
    }

    /**
     * Anlegen und Ändern: Adressen und SMTP-Server.
     *
     * @return array<string, string> Feld → Meldung
     */
    private function checkInput(Request $request, string $action, ?MailConnection $existing): array
    {
        if (! in_array($action, ['created', 'updated'], true)) {
            return [];
        }
        $errors = [];
        foreach (['from_address' => 'Absender', 'reply_to' => 'Antwortadresse'] as $field => $label) {
            $value = $request->input($field);
            if (is_string($value) && trim($value) !== '' && ! AccountAdministration::isAllowedEmail(trim($value))) {
                $errors[$field] = self::domainMessage($label);
            }
        }
        $provider = (string) ($request->input('provider') ?? $existing->provider ?? '');
        // Anbieter «log» schreibt die ganze Mail ins Server-Log: nur in Entwicklung und Test (Auflage 290)
        if ($provider === 'log' && ! app()->environment(self::LOG_ENVIRONMENTS)) {
            $errors['provider'] = '«Nur Protokoll» ist nur in Entwicklung und Test erlaubt; die Mail stünde sonst vollständig im Server-Log.';
        }
        if ($provider === 'smtp') {
            $this->checkServer($request->input('host'), $request->input('port'), $errors);
        }

        return $errors;
    }

    /**
     * Testmail: Empfänger und – bei SMTP – der gespeicherte Server.
     *
     * @return array<string, string>
     */
    private function checkTest(Request $request, ?MailConnection $connection): array
    {
        $errors = [];
        $to = $request->input('to');
        if (is_string($to) && trim($to) !== '' && ! AccountAdministration::isAllowedEmail(trim($to))) {
            $errors['to'] = self::domainMessage('Empfänger der Testmail');
        }
        if ($connection !== null && $connection->provider === 'smtp') {
            $this->checkServer($connection->host, $connection->port, $errors);
        }

        return $errors;
    }

    /** @param  array<string, string>  $errors */
    private function checkServer(mixed $host, mixed $port, array &$errors): void
    {
        if (is_string($host) && trim($host) !== '' && ($message = MailHostGuard::hostError($host)) !== null) {
            $errors['host'] = $message;
        }
        if ($port !== null && $port !== '' && ($message = MailHostGuard::portError($port)) !== null) {
            $errors['port'] = $message;
        }
    }

    private static function domainMessage(string $label): string
    {
        return '«'.$label.'»: nur Adressen der Domains '.implode(', ', AccountAdministration::allowedDomains()).'.';
    }

    /** Worker beenden sich nach dem laufenden Auftrag und starten mit den neuen Verbindungen. */
    private function restartWorkers(): void
    {
        try {
            Artisan::call('queue:restart');
        } catch (Throwable $e) {
            Log::warning('queue:restart nach Änderung des E-Mail-Versands fehlgeschlagen.', ['exception' => $e::class]);
        }
    }
}
