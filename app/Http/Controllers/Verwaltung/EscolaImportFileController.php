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
use App\Transition\SocialSecurityNumbers;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Importdateien für CMI und Escola als CSV (#142, Auflagen 780–785), mit frischem zweitem Faktor (Route), erst nach Abschluss der
 * Klasseneinteilung; ruht die Klasseneinteilung (#344), sofort und mit leeren Klassenspalten. Zwei Fassungen (#1081, Auflagen 2751, 2752):
 *
 * - Administration (Exportrechte): ohne die Spalte der AHV-Nummer.
 * - Sekretariat (transition_students.export_ahv_sensitive und die Leserechte der übrigen Angaben): mit der AHV-Nummer.
 *
 * Jeder Download steht im Leseprotokoll (Zuteilung, K5, Klasseneinteilung, dazu die AHV-Nummer bei den Kindern, deren Nummer in der Datei
 * steht; Zusammenhang «export») und als eigenes Sicherheitsereignis (nur Einschulung, Format, Fassung und Anzahl). Dateiname ohne Namen.
 */
class EscolaImportFileController extends Controller
{
    public function __invoke(Request $request, TransitionRound $round, string $format): StreamedResponse
    {
        return $this->file($request, $round, $format, false);
    }

    public function withNumber(Request $request, TransitionRound $round, string $format): StreamedResponse
    {
        // Feld ausgeschaltet (AH10, Auflage 2748): Es gibt keine solche Datei
        abort_unless(SocialSecurityNumbers::enabled(), 404);

        return $this->file($request, $round, $format, true);
    }

    private function file(Request $request, TransitionRound $round, string $format, bool $number): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_unless(in_array($format, EscolaImportFile::FORMATS, true), 404);
        abort_if($round->isHeld(), 409, RoundLock::HELD);
        abort_unless(EscolaImportFile::available($round), 409, 'Die Klasseneinteilung ist noch nicht abgeschlossen.');

        $rows = EscolaImportFile::rows($round, $format, $number);
        $ids = array_map(fn (array $r): string => $r['student']->id, $rows);
        // Sprache und Herkunft (Auflage 1351), dazu die AHV-Nummer: Das Protokoll nennt die Kinder
        $abilities = $number
            ? ['transition_students.export_ahv_sensitive', 'student_languages.read_protected', 'student_origins.read_protected']
            : ['student_languages.export_protected', 'student_origins.export_protected'];
        foreach ($abilities as $ability) {
            abort_unless($ids === [] || RoleModel::allowsRecords($user, $ability, $ids), 403);
        }
        ReadLog::placementDecisions('export', $ids, $round->id);
        ReadLog::classAssignments('export', $ids, $round->id);
        if ($number) {
            $with = array_filter($rows, fn (array $r): bool => SocialSecurityNumbers::output($r['student']) !== null);
            ReadLog::socialSecurityNumbers('export', array_values(array_map(fn (array $r): string => $r['student']->id, $with)), $round->id);
        }
        ReadLog::specialDetails('export', $ids, $round->id);
        SecurityLog::record('transition_students.escola_file_exported', Organization::id(), [
            'round_id' => $round->id,
            'format' => $format,
            'with_social_security_number' => $number,
            'count' => count($rows),
        ]);
        DataTransfers::recordDownload($round, $format === 'cmi' ? DataTransfers::CMI : DataTransfers::ESCOLA, count($rows), $number);

        return CsvDownload::stream(
            EscolaImportFile::fileName($round, $format, $number),
            [EscolaImportFile::columns($format, $number), ...array_map(fn (array $r): array => $r['row'], $rows)],
        );
    }
}
