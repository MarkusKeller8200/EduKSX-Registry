<?php

namespace App\Console\Commands;

use App\Access\RoleModel;
use App\Access\RoleSwitch;
use App\Models\RoleRequest;
use Illuminate\Console\Command;
use LogicException;

/**
 * Neues Rollenmodell prüfen, einschalten oder zurücknehmen (#322, Plan 322 M11 und M12; Ablauf in DEPLOY.md). Ohne Schalter nur
 * der Bericht. Nennt Konten nur mit ihrer Kennung.
 */
final class RoleModelCommand extends Command
{
    protected $signature = 'registry:rollenmodell
        {--umschalten : Ab jetzt gelten die Zuweisungen statt der bisherigen Rollen}
        {--zurueck : Rückweg abschliessen, nachdem REGISTRY_ACCESS_CORE zurückgestellt ist}
        {--ausnahmen=0 : Zahl der Ausnahmen aus dem Bericht, die der Auftrag zulässt}
        {--auftrag= : Geschäftsnummer des schriftlichen Auftrags der Schule}';

    protected $description = 'Neues Rollenmodell prüfen, einschalten oder zurücknehmen';

    public function handle(): int
    {
        $switch = (bool) $this->option('umschalten');
        $back = (bool) $this->option('zurueck');
        $reference = trim((string) $this->option('auftrag'));
        if ($switch && $back) {
            return $this->refuse('Bitte nur --umschalten oder --zurueck angeben.');
        }
        if (($switch || $back) && preg_match(RoleRequest::REFERENCE_PATTERN, $reference) !== 1) {
            return $this->refuse('--auftrag mit der Geschäfts- oder Beschlussnummer angeben, ohne Namen.');
        }
        try {
            if ($back) {
                RoleSwitch::back($reference);
                $this->info('Rückweg abgeschlossen. Rollen, die ab jetzt vergeben werden, gelten wieder. Frühere gelten nur, soweit sie bestätigt sind.');

                return self::SUCCESS;
            }
            $report = RoleSwitch::report();
            $this->section('Hinweise', $report['notes']);
            $this->section('Hindernisse', $report['problems']);
            $this->section('Ausnahmen', $report['exceptions']);
            $count = count($report['exceptions']);
            if ($report['problems'] !== []) {
                return RoleModel::active() && ! $switch ? self::SUCCESS : self::FAILURE;
            }
            if (! $switch) {
                $this->info('Bereit zum Umschalten'.($count > 0 ? ' mit --ausnahmen='.$count.', wenn der Auftrag jede einzeln zulässt.' : '.'));

                return self::SUCCESS;
            }
            if ((string) $count !== trim((string) $this->option('ausnahmen'))) {
                return $this->refuse('Der Bericht nennt '.$count.' Ausnahmen. Lässt der Auftrag jede zu, --ausnahmen='.$count.' angeben.');
            }
            RoleSwitch::switch($reference, $count);
        } catch (LogicException $e) {
            return $this->refuse($e->getMessage());
        }
        $this->info('Umgeschaltet: Es gelten die Zuweisungen.');

        return self::SUCCESS;
    }

    /** @param  list<string>  $lines */
    private function section(string $title, array $lines): void
    {
        if ($lines !== []) {
            $this->line($title.':');
            foreach ($lines as $line) {
                $this->line('- '.$line);
            }
        }
    }

    private function refuse(string $text): int
    {
        $this->error($text);

        return self::FAILURE;
    }
}
