<?php

namespace App\Transition\Assistant\Steps;

use App\Escola\EscolaRoundProgress;
use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;

/**
 * Schritt 12: Import in Escola inkl. Formulare (#116). Stand aus EscolaRoundProgress (nur Zahlen, keine Namen); Links
 * auf den Sammellauf (escola_transfers.write) und den CSV-Export (transition_students.export + read_sensitive). CMI:
 * Format OFFEN, nicht umgesetzt.
 */
final class EscolaImport extends BaseStep
{
    public function key(): string
    {
        return 'escola_import';
    }

    public function order(): int
    {
        return 120;
    }

    public function label(): string
    {
        return 'Import in Escola inkl. Formulare';
    }

    public function office(): string
    {
        return 'Verwaltung Sek (Administration)';
    }

    public function state(RoundSnapshot $snapshot): StepState
    {
        $progress = self::progressOf($snapshot);

        return $progress->total === 0 ? StepState::Open : self::fromCounts($progress->transferred, $progress->total);
    }

    public function progress(RoundSnapshot $snapshot): string
    {
        return self::progressOf($snapshot)->label();
    }

    public function link(RoundSnapshot $snapshot): ?array
    {
        if ($snapshot->can('escola_transfers.write')) {
            return ['href' => '/verwaltung/escola/einschulungen/'.$snapshot->round->id.'/sammellauf', 'label' => 'Sammellauf Escola'];
        }

        return $snapshot->can('transition_students.export') && $snapshot->can('placement_decisions.read_sensitive')
            ? ['href' => '/verwaltung/einschulungen/'.$snapshot->round->id, 'label' => 'Export (CSV) auf der Einschulung']
            : null;
    }

    public function note(RoundSnapshot $snapshot): string
    {
        return $snapshot->can('escola_transfers.write')
            ? 'Export der eingeteilten Lernenden (CSV) auf der Seite der Einschulung; CMI folgt, sobald das Format feststeht.'
            : 'Durch die Administration.';
    }

    private static function progressOf(RoundSnapshot $snapshot): EscolaRoundProgress
    {
        /** @var EscolaRoundProgress */
        return $snapshot->remember('escola_progress', fn (): EscolaRoundProgress => EscolaRoundProgress::forRound($snapshot->round));
    }
}
