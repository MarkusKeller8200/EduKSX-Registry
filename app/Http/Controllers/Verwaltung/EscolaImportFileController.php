<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Support\CsvDownload;
use App\Support\Organization;
use App\Transition\Export\EscolaImportFile;
use App\Transition\ReadLog;
use EduKSX\Core\Security\SecurityLog;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Importdateien für CMI und Escola als CSV (#142, Auflagen 780–785): nur mit transition_students.export,
 * transition_students.export_ahv_sensitive, placement_decisions.read_sensitive und transition_students.read_personal sowie frischem zweitem Faktor (Route), erst
 * nach Abschluss der Klasseneinteilung; ruht die Klasseneinteilung (#344), sofort und mit leeren Klassenspalten. Enthält AHV (K3) und K5 (Entscheid Markus 11.12.2026, Auflage 780). Jeder
 * Download steht im Leseprotokoll (Zuteilung, AHV, K5, Klasseneinteilung; Zusammenhang «export») und als eigenes
 * Sicherheitsereignis (nur Einschulung, Format und Anzahl). Dateiname ohne Namen.
 */
class EscolaImportFileController extends Controller
{
    public function __invoke(TransitionRound $round, string $format): StreamedResponse
    {
        abort_unless(in_array($format, EscolaImportFile::FORMATS, true), 404);
        abort_unless(EscolaImportFile::available($round), 409, 'Die Klasseneinteilung ist noch nicht abgeschlossen.');

        $rows = EscolaImportFile::rows($round, $format);
        $ids = array_map(fn (array $r): string => $r['student']->id, $rows);
        ReadLog::placementDecisions('export', $ids, $round->id);
        ReadLog::classAssignments('export', $ids, $round->id);
        ReadLog::socialSecurityNumbers('export', $ids, $round->id);
        ReadLog::specialDetails('export', $ids, $round->id);
        SecurityLog::record('transition_students.escola_file_exported', Organization::id(), [
            'round_id' => $round->id,
            'format' => $format,
            'count' => count($rows),
        ]);

        return CsvDownload::stream(
            EscolaImportFile::fileName($round, $format),
            [EscolaImportFile::columns($format), ...array_map(fn (array $r): array => $r['row'], $rows)],
        );
    }
}
