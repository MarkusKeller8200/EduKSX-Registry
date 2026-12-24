<?php

namespace App\Retention\Categories;

use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\TransitionRound;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Import-Läufe (import_runs mit Spaltennamen der Datei, Auflagen 136, 965): Stichtag + 30 Tage, alle Stände. Zeilen
 * der Vorschau (import_rows) gehen über den Fremdschlüssel mit; der Verweis bei Kindern, Erziehungsberechtigten und
 * Lieferaufträgen wird leer (SET NULL). Zurückgestellt («andere Frist», Auflage 962), solange der Lieferauftrag der
 * Gemeinde in dieser Einschulung nicht abgeschlossen ist: dort hängt «aus der Liste» am Lauf (Löschen von Hand,
 * Auflage 508). Gezählt: Läufe.
 *
 * @extends RecordCategory<ImportRun>
 */
final class ImportRunCategory extends RecordCategory
{
    public function key(): string
    {
        return 'import_runs';
    }

    protected function due(TransitionRound $round): CarbonImmutable
    {
        return RetentionDates::importRunsDue($round);
    }

    protected function candidates(TransitionRound $round, CarbonImmutable $asOf): Builder
    {
        return ImportRun::query()->where('transition_round_id', $round->id);
    }

    protected function hold(Model $record, TransitionRound $round, CarbonImmutable $asOf): ?string
    {
        $open = MunicipalityDelivery::query()->where('transition_round_id', $round->id)
            ->where('sending_municipality_id', $record->sending_municipality_id)->whereNull('completed_at')->whereNull('ended_at')->exists();

        return $open ? 'dependency' : null;
    }
}
