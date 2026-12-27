<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\RoleModel;
use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Models\User;
use App\Support\CsvDownload;
use App\Support\Organization;
use App\Transition\Closing\DataTransfers;
use App\Transition\Export\EscolaImportFile;
use App\Transition\ReadLog;
use App\Transition\RoundLock;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Importdateien für CMI und Escola als CSV (#142, Auflagen 780–785): nur mit transition_students.export,
 * transition_students.export_ahv_sensitive, transition_students.export_special_details, student_languages.export_protected, student_origins.export_protected, placement_decisions.read_sensitive und transition_students.read_personal sowie frischem zweitem Faktor (Route), erst
 * nach Abschluss der Klasseneinteilung; ruht die Klasseneinteilung (#344), sofort und mit leeren Klassenspalten. Enthält AHV (K3) und K5 (Entscheid Markus 11.12.2026, Auflage 780). Jeder
 * Download steht im Leseprotokoll (Zuteilung, AHV, K5, Klasseneinteilung; Zusammenhang «export») und als eigenes
 * Sicherheitsereignis (nur Einschulung, Format und Anzahl). Dateiname ohne Namen.
 */
class EscolaImportFileController extends Controller
{
    public function __invoke(Request $request, TransitionRound $round, string $format): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_unless(in_array($format, EscolaImportFile::FORMATS, true), 404);
        abort_if($round->isHeld(), 409, RoundLock::HELD);
        abort_unless(EscolaImportFile::available($round), 409, 'Die Klasseneinteilung ist noch nicht abgeschlossen.');

        $rows = EscolaImportFile::rows($round, $format);
        $ids = array_map(fn (array $r): string => $r['student']->id, $rows);
        // Sprache und Herkunft (Auflage 1351): Das Protokoll nennt die Kinder
        foreach (['student_languages.export_protected', 'student_origins.export_protected'] as $ability) {
            abort_unless($ids === [] || RoleModel::allowsRecords($user, $ability, $ids), 403);
        }
        ReadLog::placementDecisions('export', $ids, $round->id);
        ReadLog::classAssignments('export', $ids, $round->id);
        ReadLog::socialSecurityNumbers('export', $ids, $round->id);
        ReadLog::specialDetails('export', $ids, $round->id);
        SecurityLog::record('transition_students.escola_file_exported', Organization::id(), [
            'round_id' => $round->id,
            'format' => $format,
            'count' => count($rows),
        ]);
        DataTransfers::recordDownload($round, $format === 'cmi' ? DataTransfers::CMI : DataTransfers::ESCOLA, count($rows));

        return CsvDownload::stream(
            EscolaImportFile::fileName($round, $format),
            [EscolaImportFile::columns($format), ...array_map(fn (array $r): array => $r['row'], $rows)],
        );
    }
}
