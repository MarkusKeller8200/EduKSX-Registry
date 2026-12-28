<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Support\CsvDownload;
use App\Support\Organization;
use App\Transition\Closing\DataTransfers;
use App\Transition\Export\PlacementExport;
use App\Transition\ReadLog;
use EduKSX\Core\Security\SecurityLog;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export der eingeteilten Lernenden einer Einschulung als CSV (#116, Auflagen 274–276): nur mit
 * transition_students.export und placement_decisions.read_sensitive sowie frischem zweitem Faktor (Route). Jeder
 * Download steht im Leseprotokoll (Zusammenhang «export») und als eigenes Sicherheitsereignis (nur Einschulung und
 * Anzahl). Dateiname ohne Namen.
 */
class PlacementExportController extends Controller
{
    public function __invoke(TransitionRound $round): StreamedResponse
    {
        $rows = PlacementExport::rows($round);
        $ids = array_map(fn (array $r): string => $r['student']->id, $rows);
        ReadLog::placementDecisions('export', $ids, $round->id);
        SecurityLog::record('transition_students.exported', Organization::id(), [
            'round_id' => $round->id,
            'count' => count($rows),
        ]);
        DataTransfers::recordDownload($round, DataTransfers::LIST, count($rows));

        return CsvDownload::stream(
            PlacementExport::fileName($round),
            [PlacementExport::columns($round), ...array_map(fn (array $r): array => $r['row'], $rows)],
        );
    }
}
