<?php

namespace App\Console\Commands;

use App\Retention\RetentionCatalog;
use App\Retention\RetentionDates;
use App\Retention\RetentionPreview;
use App\Retention\RetentionRunner;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;

/**
 * Löschfristen der Übertrittsdaten (#22): täglich je Schule (routes/console.php). Mit --vorschau nur zählen: je
 * Einschulung und Kategorie fällig jetzt, fällig in den nächsten --tage Tagen und zurückgestellt (Rekurs,
 * Signaturdienst, andere Frist) – nur Zahlen, keine Namen; schreibt und protokolliert nichts. Ohne --vorschau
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
            $days = is_numeric($this->option('tage')) ? max(0, (int) $this->option('tage')) : null;
            $preview = RetentionPreview::build($runner, $now, $days);
            $days = $preview['days'];
            $failed = $preview['failed'];
            $table = array_map(fn (array $r): array => [
                $r['round'], $r['label'], $r['active'] ? 'löschen' : 'nur zählen',
                $r['due_now'], $r['due_soon'], $r['deferred_appeal'], $r['deferred_remote'], $r['deferred_dependency'],
            ], $preview['rows']);
            $this->info("Vorschau (nichts gelöscht), fällig in den nächsten {$days} Tagen:");
            $this->table(['Einschulung', 'Kategorie', 'Lauf', 'fällig jetzt', "in {$days} Tagen", 'zurückgestellt Rekurs', 'zurückgestellt Signaturdienst', 'zurückgestellt andere Frist'], $table);
            if ($failed > 0) {
                $this->error("Fehler in der Vorschau: {$failed} (nur gezählt, nicht protokolliert).");

                return self::FAILURE;
            }

            return self::SUCCESS;
        }

        $rows = $runner->run($now, true);
        $failed = 0;
        $restricted = 0;
        $table = [];
        foreach ($rows as $row) {
            $failed += $row['count']->failed;
            $restricted += $row['count']->deferredRestricted;
            if ($row['count']->any()) {
                $table[] = [$row['round'], $labels[$row['category']] ?? $row['category'], $row['active'] ? $row['count']->deleted : 'nur gezählt: '.$row['count']->deleted, $row['count']->deferred(), $row['count']->failed];
            }
        }
        $this->table(['Einschulung', 'Kategorie', 'gelöscht', 'zurückgestellt', 'Fehler'], $table);
        if ($restricted > 0) {
            // nur als Summe: je Einschulung und Kategorie wäre eine 1 oft ein bestimmtes Kind (#506)
            $this->info("Zurückgestellt wegen eingeschränkter Bearbeitung: {$restricted}.");
        }
        if ($failed > 0) {
            $this->error("Fehler: {$failed} (Sicherheitsprotokoll retention.failed).");

            return self::FAILURE;
        }
        $this->info('Löschfristen angewendet.');

        return self::SUCCESS;
    }
}
