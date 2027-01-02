<?php

namespace App\Http\Middleware;

use App\Access\AccountAdministration;
use App\Mail\MailSettingsChangedMail;
use App\Support\MailFailureReason;
use App\Support\MailHostGuard;
use App\Support\MailRoutes;
use App\Support\MailRouting;
use App\Support\Organization;
use App\Testing\TestMode;
use Closure;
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
 * - Vorher: Absender und Antwortadresse nur aus den erlaubten Domains (Einstellung accounts.allowed_domains, leer = alle;
 *   Auflage 283). Den Empfänger der Testmail prüft registry nicht (#320, Entscheid Markus 14.12.2026): sie enthält
 *   keine Personendaten und geht an die eingegebene Adresse, auch im Testmodus ohne Umleitung (Auflage 1211). SMTP-Server ohne interne Adressen und nur mit den
 *   Ports 25, 465, 587, 2525 (`MailHostGuard`, Auflage 284) – beim Speichern und vor jeder Testmail; Anbieter «log»
 *   nur in local und testing (wie Core, `MailConnections::logProviderAllowed()`, Auflage 290). Verstösse: 422 mit
 *   `message` und `errors` wie die Validierung von Laravel, im Sicherheitsprotokoll `mail.connection_rejected` nur mit
 *   Aktion, ID der Verbindung und Feldnamen.
 * - Danach `MailRouting::refresh()`: Core übernimmt die Verbindungen nach jeder Änderung neu; eine ungeprüfte
 *   Standard-Verbindung versendet trotzdem nicht.
 * - Nachher: nach jeder erfolgreichen Änderung `queue:restart` (auch nach einer erfolgreichen Testmail, die die
 *   Standard-Verbindung freischaltet), damit die Worker die Verbindungen neu übernehmen (Core übernimmt sie einmal je
 *   Prozess); eine gelöschte Verbindung fällt aus dem Versand nach Mailart. Das gilt auch für «Trennen» des Versandkontos; den
 *   Rücksprung von Microsoft behandelt `MailCommunicationController::microsoftCallback()` gleich (#1071).
 *
 * Seit eduksx/core 0.8 (#117) protokolliert Core Änderungen und Testmails selbst (`mail.connection_created`,
 * `_updated`, `_default_set`, `_activated`, `_deactivated`, `_deleted`, `_tested`, `_test_failed`; nur ID der
 * Verbindung, Anbieter und Feldnamen, Auflage 282) und weist die Testmail bei gesperrtem Versand mit 409 ab. Die
 * eigenen Einträge und die eigene Sperre sind deshalb entfallen (sonst doppelt).
 */
final class MailConnectionAudit
{
    /** Routenname → Aktion. */
    private const ACTIONS = [
        'admin.mail.store' => 'created',
        'admin.mail.update' => 'updated',
        'admin.mail.destroy' => 'deleted',
        'admin.mail.default' => 'default_changed',
        'admin.mail.active' => 'activation_changed',
        'admin.mail.test' => 'tested',
        'admin.mail.microsoft.disconnect' => 'signed_out',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $action = self::ACTIONS[(string) $request->route()?->getName()] ?? null;
        if ($action === null) {
            return $next($request);
        }
        $id = $request->route('connection');
        $existing = is_string($id) ? MailConnection::query()->find($id) : null;

        $errors = $action === 'tested' ? $this->checkTest($existing) : $this->checkInput($request, $action, $existing);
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

        // Testmail an die eingegebene Adresse, ohne Umleitung des Testmodus (#320, Auflage 1211); Demo bleibt gesperrt
        $response = $action === 'tested' ? TestMode::withoutRedirect(fn (): Response => $next($request)) : $next($request);
        // Core übernimmt die Verbindungen nach jeder Änderung neu: ungeprüfte Standard-Verbindung nicht verwenden
        MailRouting::refresh();
        if (! $response->isSuccessful()) {
            return $action === 'tested' && $existing !== null ? $this->explainTestFailure($response, $existing) : $response;
        }

        // Gelöschte Verbindung aus dem Versand nach Mailart nehmen (#131, Auflage 553)
        if ($action === 'deleted' && is_string($id)) {
            MailRoutes::forget($id, (string) $request->user()?->getAuthIdentifier());
        }
        // auch nach einer erfolgreichen Testmail: «geprüft» schaltet die Standard-Verbindung für den Versand frei
        self::restartWorkers();
        if ($action !== 'tested') {
            MailSettingsChangedMail::notify();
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
        if ($provider === 'log' && ! MailConnections::logProviderAllowed()) {
            $errors['provider'] = '«Nur Protokoll» ist nur in Entwicklung und Test erlaubt; die Mail stünde sonst vollständig im Server-Log.';
        }
        if ($provider === 'smtp') {
            $this->checkServer($request->input('host'), $request->input('port'), $errors);
        }

        return $errors;
    }

    /**
     * Testmail: nur der gespeicherte Server (bei SMTP). Der Empfänger ist frei (#320, Auflage 1211); Core prüft das Format.
     *
     * @return array<string, string>
     */
    private function checkTest(?MailConnection $connection): array
    {
        $errors = [];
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

    /**
     * Testmail fehlgeschlagen (#143): statt nur des Klassennamens aus Core einen klaren Grund nennen
     * (`MailFailureReason`), im Problem-Body zusätzlich `reason`; im Sicherheitsprotokoll nur Grund und SMTP-Code
     * (`mail.connection_test_reason`, Auflage 346).
     */
    private function explainTestFailure(Response $response, MailConnection $connection): Response
    {
        // Anbieter-API: Der Core nennt den Grund seit 0.22 selbst
        if ($connection->provider !== 'smtp' || $response->getStatusCode() !== 422 || ! $response instanceof JsonResponse) {
            return $response;
        }
        $data = $response->getData(true);
        if (! is_array($data) || ($data['code'] ?? null) !== 'mail_test_failed') {
            return $response;
        }
        try {
            $diagnosis = MailFailureReason::diagnose($connection, (string) ($data['detail'] ?? ''));
        } catch (Throwable $e) {
            report($e);

            return $response;
        }
        $message = MailFailureReason::message($diagnosis['reason'], $diagnosis['code']);
        $data['detail'] = $message;
        $data['reason'] = $diagnosis['reason'];
        $data['errors'] = ['to' => [$message]];
        SecurityLog::record('mail.connection_test_reason', Organization::id(), [
            'connection_id' => $connection->id,
            'reason' => $diagnosis['reason'],
            'smtp_code' => $diagnosis['code'],
        ]);

        return $response->setData($data);
    }

    /** Worker beenden sich nach dem laufenden Auftrag und starten mit den neuen Verbindungen. */
    public static function restartWorkers(): void
    {
        try {
            Artisan::call('queue:restart');
        } catch (Throwable $e) {
            Log::warning('queue:restart nach Änderung des E-Mail-Versands fehlgeschlagen.', ['exception' => $e::class]);
        }
    }
}
