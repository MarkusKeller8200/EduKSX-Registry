<?php

namespace App\Console\Commands;

use App\Access\Ident\IdentHandover;
use App\Access\Ident\IdentRoles;
use App\Http\Controllers\Verwaltung\SubjectAccessController;
use App\Models\RoleRequest;
use App\Models\User;
use EduKSX\Core\Access\AssignmentRefused;
use EduKSX\Core\Access\IdentAccessFailed;
use Illuminate\Console\Command;
use LogicException;
use Throwable;

/**
 * Die Schule EduKSX-Ident zuordnen oder die Zuordnung aufheben (#433): nur auf dem Server, nach der Bestätigung durch den
 * Organisations-Admin. Beides beendet alle Sitzungen. Die Ausgabe nennt keine Konten. Ablauf: DEPLOY.md.
 */
class IdentHandoverCommand extends Command
{
    protected $signature = 'registry:ident-zuordnung
        {aktion : pruefen, ausfuehren oder aufheben}
        {--auftrag= : Geschäftsnummer des schriftlichen Auftrags, dieselbe wie bei der Bestätigung (Pflicht, ausser bei pruefen)}';

    protected $description = 'Die Schule EduKSX-Ident zuordnen oder die Zuordnung aufheben';

    public function handle(): int
    {
        $action = (string) $this->argument('aktion');
        $reference = trim(is_string($this->option('auftrag')) ? $this->option('auftrag') : '');
        if (! in_array($action, ['pruefen', 'ausfuehren', 'aufheben'], true)) {
            return $this->refuse('Aktion: pruefen, ausfuehren oder aufheben.');
        }
        if ($action === 'pruefen') {
            return $this->check();
        }
        if (preg_match(RoleRequest::REFERENCE_PATTERN, $reference) !== 1 || preg_match(SubjectAccessController::REFERENCE_DIGIT, $reference) !== 1) {
            return $this->refuse('--auftrag: Geschäftsnummer angeben (mit mindestens einer Ziffer, höchstens 50 Zeichen), keine Namen.');
        }
        try {
            return $action === 'ausfuehren' ? $this->lead($reference) : $this->release($reference);
        } catch (LogicException|AssignmentRefused|IdentAccessFailed $e) {
            return $this->refuse($e->getMessage());
        }
    }

    private function check(): int
    {
        $problems = IdentHandover::problems();
        foreach ($problems as $problem) {
            $this->line('- '.$problem);
        }
        if ($problems !== []) {
            return self::FAILURE;
        }
        if (IdentHandover::switchedOff()) {
            foreach (IdentRoles::problems() as $missing) {
                $this->warn('Mit dem Schalter zusammen nötig: '.$missing);
            }
        }
        $this->info(IdentHandover::switchedOff()
            ? 'Bereit. Jetzt REGISTRY_IDENT_ROLES einschalten, neu starten und am selben Tag zuordnen.'
            : 'Bereit zum Zuordnen.');

        return self::SUCCESS;
    }

    private function lead(string $reference): int
    {
        $rested = IdentHandover::execute($reference);
        $this->info("EduKSX-Ident führt die Schule. Sofort ruhende Zuweisungen: {$rested}.");
        $ended = $this->endSessions($reference);   // zuerst, damit kein Fehler danach alte Sitzungen offen lässt
        try {
            $fresh = IdentHandover::fetchState();
        } catch (Throwable $e) {
            report($e);
            $fresh = false;
        }
        if (! $fresh) {
            $this->warn('Der Sperrstand liess sich noch nicht abgleichen. Bis dahin sind Rechte auf besonders geschützte Daten verweigert; der nächste Versuch folgt in einer Minute.');
        }
        $this->line('Jetzt in EduKSX-Ident `ident.access.changed` für die Registry abonnieren.');

        return $ended;
    }

    private function release(string $reference): int
    {
        $only = User::query()->whereNotNull('ident_only_at')->whereNull('disabled_at')->count();
        if ($only > 0) {
            $this->warn("Konten ohne eigenes Passwort: {$only}. Sie haben danach keinen Zugang, bis sie einzeln umgestellt sind (registry:ident-konto-umstellen).");
        }
        if ($this->input->isInteractive() && ! $this->confirm('Zuordnung aufheben? Verknüpfte Konten haben danach keine Rechte, bis Funktionen neu vergeben sind.')) {
            return self::FAILURE;
        }
        $notified = IdentHandover::release($reference);
        $ended = $this->endSessions($reference);
        if (IdentHandover::led()) {
            // Eine Anmeldung bei Ident, die gerade lief, ordnete die Schule wieder zu
            return $this->refuse('Während des Aufhebens kam noch eine Anmeldung über EduKSX-Ident. Bitte den Befehl wiederholen.');
        }
        $this->info('Zuordnung aufgehoben. Ruhende Funktionen bleiben ohne Wirkung; Funktionen nicht verknüpfter Konten, die noch nicht ruhten, gelten weiter.');
        if (! $notified) {
            $this->warn('Die Funktionsadresse der Schulleitung fehlt: keine Mitteilung gesendet. Bitte die Schulleitung selbst informieren.');
        }
        $this->line('Nächste Schritte: `ident.access.changed` in EduKSX-Ident abbestellen, REGISTRY_IDENT_ROLES leeren und neu starten.');
        $this->line('Dann den ersten Organisations-Admin einsetzen: registry:halt-einrichten <Kennung> --auftrag=… --kuerzel=…, mit einem Konto ohne Verknüpfung. Die übrigen Funktionen vergibt die Schule neu.');

        return $ended;
    }

    private function endSessions(string $reference): int
    {
        try {
            if ($this->call('registry:sitzungen-beenden', ['--ausfuehren' => true, '--grund' => $reference]) === self::SUCCESS) {
                return self::SUCCESS;
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $this->refuse('Der Schritt ist ausgeführt, aber nicht alle Sitzungen sind beendet. Bitte sofort registry:sitzungen-beenden --ausfuehren --grund=… ausführen.');
    }

    private function refuse(string $text): int
    {
        $this->error($text);

        return self::FAILURE;
    }
}
