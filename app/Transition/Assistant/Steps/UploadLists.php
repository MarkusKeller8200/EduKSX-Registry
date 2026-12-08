<?php

namespace App\Transition\Assistant\Steps;

use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;

/** Schritt 3: Listen hochladen – heute Import durch die Sek; Stand je Gemeinde «Import übernommen» (#110, #24). */
final class UploadLists extends BaseStep
{
    public function key(): string
    {
        return 'upload_lists';
    }

    public function order(): int
    {
        return 30;
    }

    public function label(): string
    {
        return 'Listen hochladen (Kinder, Eltern, Klassenlehrpersonen)';
    }

    public function office(): string
    {
        return 'Verwaltung Primar';
    }

    public function state(RoundSnapshot $snapshot): StepState
    {
        return self::fromCounts($snapshot->municipalitiesImported(), $snapshot->municipalitiesTotal());
    }

    public function progress(RoundSnapshot $snapshot): string
    {
        return $snapshot->municipalitiesImported().' von '.$snapshot->municipalitiesTotal().' Gemeinden mit übernommenem Import';
    }

    public function link(RoundSnapshot $snapshot): ?array
    {
        return $snapshot->can('imports.write') && ! $snapshot->closed()
            ? ['href' => '/verwaltung/einschulungen/'.$snapshot->round->id.'/import', 'label' => 'Liste einlesen']
            : null;
    }

    public function note(RoundSnapshot $snapshot): string
    {
        return 'Heute liest die Verwaltung Sek die Listen ein; das Hochladen durch die Primar-Verwaltungen folgt (#111).';
    }
}
