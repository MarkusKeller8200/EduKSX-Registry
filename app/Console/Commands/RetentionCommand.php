<?php

namespace App\Console\Commands;

use App\Retention\RetentionCatalog;
use App\Retention\RetentionDates;
use App\Retention\RetentionRunner;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;

/**
 * Löschfristen der Übertrittsdaten (#22): täglich je Schule (routes/console.php). Mit --vorschau nur zählen: je
 * Einschulung und Kategorie fällig jetzt, fällig in den nächsten --tage Tagen und zurückgestellt (Rekurs,
 * Signaturdienst, Archivpflicht) – nur Zahlen, keine Namen; schreibt und protokolliert nichts. Ohne --vorschau
 * löschen und den Nachweis ins Sicherheitsprotokoll schreiben (App\Retention\RetentionRunner). Fehler je Kind werden
 * gezählt (auch Fehler einer ganzen Kategorie), der Lauf geht weiter und endet mit Fehlercode; die Vorschau
 * endet bei Fehlern ebenfalls mit Fehlercode.
 */
class RetentionCommand extends Command implements Isolatable
{
    protected $signature = 'registry:loeschfristen {--vorschau : nur zählen, nichts löschen} {--tage= : Vorschau: fällig in so vielen Tagen (Vorgabe 30)}';

    protected $description = 'Übertrittsdaten nach Ablauf der Löschfristen löschen (Vorschau mit --vorschau)';

    public function handle(RetentionRunner $runner): int
    {
        $now = CarbonImmutable::now(RetentionDates::TIMEZONE);
        $labels = array_map(fn (array $c): string => $c['label'], RetentionCatalog::all());
        if ((bool) $this->option('vorschau')) {
            $days = is_numeric($this->option('tage')) ? max(0, (int) $this->option('tage')) : RetentionDates::int('preview_days', 30);
            $current = $runner->run($now, false);
            $later = $runner->run($now->addDays($days), false);
            $table = [];
            $failed = 0;
            foreach ($current as $i => $row) {
                $failed += $row['count']->failed + $later[$i]['count']->failed;
                $soon = max(0, $later[$i]['count']->deleted - $row['count']->deleted);
                if ($row['count']->deleted + $soon + $row['count']->deferred() === 0) {
                    continue;
                }
                $table[] = [
                    $row['round'], $labels[$row['category']] ?? $row['category'], $row['active'] ? 'löschen' : 'nur zählen',
                    $row['count']->deleted, $soon, $row['count']->deferredAppeal, $row['count']->deferredRemote, $row['count']->deferredArchive,
                ];
            }
            $this->info("Vorschau (nichts gelöscht), fällig in den nächsten {$days} Tagen:");
            $this->table(['Einschulung', 'Kategorie', 'Lauf', 'fällig jetzt', "in {$days} Tagen", 'zurückgestellt Rekurs', 'zurückgestellt Signaturdienst', 'zurückgestellt Archivpflicht'], $table);
            if ($failed > 0) {
                $this->error("Fehler in der Vorschau: {$failed} (nur gezählt, nicht protokolliert).");

                return self::FAILURE;
            }

            return self::SUCCESS;
        }

        $rows = $runner->run($now, true);
        $failed = 0;
        $table = [];
        foreach ($rows as $row) {
            $failed += $row['count']->failed;
            if ($row['count']->any()) {
                $table[] = [$row['round'], $labels[$row['category']] ?? $row['category'], $row['active'] ? $row['count']->deleted : 'nur gezählt: '.$row['count']->deleted, $row['count']->deferred(), $row['count']->failed];
            }
        }
        $this->table(['Einschulung', 'Kategorie', 'gelöscht', 'zurückgestellt', 'Fehler'], $table);
        if ($failed > 0) {
            $this->error("Fehler: {$failed} (Sicherheitsprotokoll retention.failed).");

            return self::FAILURE;
        }
        $this->info('Löschfristen angewendet.');

        return self::SUCCESS;
    }
}
