<?php

namespace App\Transition\Assistant\Steps;

use App\Escola\EscolaRoundProgress;
use App\Support\Features;
use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;
use App\Transition\Closing\DataTransfers;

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
        return Features::escolaTransfer() ? 'Escola-Import mit Formularen' : 'Daten an die Schulverwaltung übergeben';
    }

    public function office(): string
    {
        return 'Verwaltung Sek (Administration)';
    }

    public function state(RoundSnapshot $snapshot): StepState
    {
        // direkte Übertragung ruht (#346): Den Stand der Übergabe per CSV meldet die Bestätigung unter «Abschluss und Datenübernahme» (#645)
        if (! Features::escolaTransfer()) {
            return match (self::transfer($snapshot)) {
                'confirmed' => StepState::Done,
                'no_download' => StepState::Open,
                default => StepState::Running,
            };
        }
        $progress = self::progressOf($snapshot);

        return $progress->total === 0 ? StepState::Open : self::fromCounts($progress->transferred, $progress->total);
    }

    public function progress(RoundSnapshot $snapshot): string
    {
        if (Features::escolaTransfer()) {
            return self::progressOf($snapshot)->label();
        }

        return match (self::transfer($snapshot)) {
            'confirmed' => 'Datenübernahme bestätigt',
            'no_download' => 'Noch keine Importdatei heruntergeladen',
            default => 'Importdatei heruntergeladen, Übernahme noch nicht bestätigt',
        };
    }

    public function link(RoundSnapshot $snapshot): ?array
    {
        // direkte Übertragung ruht (#346): dann führt der Schritt zu den CSV-Dateien
        if (Features::escolaTransfer() && $snapshot->can('escola_transfers.write')) {
            return ['href' => '/verwaltung/escola/einschulungen/'.$snapshot->round->id.'/sammellauf', 'label' => 'Sammellauf Escola'];
        }

        return $snapshot->can('transition_students.export') && $snapshot->can('placement_decisions.read_sensitive')
            ? ['href' => '/verwaltung/abschluss?einschulung='.$snapshot->round->id, 'label' => 'Abschluss und Datenübernahme']
            : null;
    }

    public function note(RoundSnapshot $snapshot): string
    {
        if (! Features::escolaTransfer()) {
            return 'Übergabe an CMI und Escola über die Importdateien (CSV) unter «Abschluss und Datenübernahme». Die Registry prüft nicht, ob die Dateien eingelesen sind; abgeschlossen ist der Schritt, sobald die Übernahme dort bestätigt ist.';
        }

        return $snapshot->can('escola_transfers.write')
            ? 'Export der eingeteilten Lernenden (CSV) unter «Abschluss und Datenübernahme»; CMI folgt, sobald das Format feststeht.'
            : 'Durch die Administration.';
    }

    /** @return 'no_download'|'open'|'outdated'|'confirmed' */
    private static function transfer(RoundSnapshot $snapshot): string
    {
        return $snapshot->remember('data_transfer', fn (): string => DataTransfers::status($snapshot->round)['state']);
    }

    private static function progressOf(RoundSnapshot $snapshot): EscolaRoundProgress
    {
        /** @var EscolaRoundProgress */
        return $snapshot->remember('escola_progress', fn (): EscolaRoundProgress => EscolaRoundProgress::forRound($snapshot->round));
    }
}
