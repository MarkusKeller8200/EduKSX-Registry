<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Access\HouseSight;
use App\Access\PrimaryAccessEnd;
use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Retention\RetentionDates;
use App\Signature\SignatureWorkflow;
use App\Statistics\StatisticsArchive;
use App\Transition\ClassAssignment\ClassAnnouncement;
use App\Transition\ClassAssignment\ClassTeachers;
use App\Transition\Closing\ClosingChecklist;
use App\Transition\Closing\DataTransfers;
use App\Transition\CurrentRound;
use App\Transition\Export\EscolaImportFile;
use App\Transition\Export\PlacementExport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Übertritt › Abschluss und Datenübernahme (#572, #644, #645): Dateien einer Einschulung (#116, #142), Vergleich ihrer Felder
 * und Abschlusskontrolle; nur Zahlen, keine Namen. Die Route verlangt die Rechte beider Abschnitte
 * (transition_students.export und placement_decisions.read_sensitive); die Downloads prüfen ihre Rechte selbst.
 */
class RoundExportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $user = $user instanceof User ? $user : null;
        $rounds = TransitionRound::query()->orderByDesc('school_year_start')->get();
        $selected = $request->query('einschulung');
        $round = is_string($selected) ? $rounds->firstWhere('id', $selected) : null;
        $round ??= CurrentRound::find();
        $shows = fn (string $ability): bool => AccountRights::has($user, $ability);
        // Export der eingeteilten Lernenden (#116): nur Zahlen, nur mit beiden Rechten (Auflagen 275, 279)
        $export = $round !== null && AccountRights::granted($user, 'transition_students.export', 'placement_decisions.read_sensitive')
            ? PlacementExport::count($round)
            : null;
        $transfer = $round !== null ? DataTransfers::status($round) : null;
        $compare = $request->query('ansicht') === 'vergleich';

        return Inertia::render('verwaltung/abschluss', [
            'rounds' => $rounds->map(fn (TransitionRound $r): array => ['id' => $r->id, 'name' => $r->name, 'school_year' => $r->schoolYearLabel('lang')])->values()->all(),
            'round' => $round !== null ? [
                'id' => $round->id,
                'name' => $round->name,
                'school_year' => $round->schoolYearLabel('lang'),
                'status' => $round->status->value,
                'status_label' => $round->statusLabel(),
                'held' => $round->isHeld(),
                'closed_at' => $round->closed_at?->toIso8601String(),
                'lock_version' => $round->lock_version,
            ] : null,
            'export' => $export,
            // Importdateien für CMI und Escola (#142): nur ob verfügbar (Klasseneinteilung abgeschlossen), nur mit allen Rechten der Route
            'escola_file' => $round !== null && ! $round->isHeld() && $shows('transition_students.export') && $shows('transition_students.export_ahv_sensitive') && $shows('transition_students.export_special_details') && $shows('student_languages.export_protected') && $shows('student_origins.export_protected') && $shows('placement_decisions.read_sensitive') && $shows('transition_students.read_personal')
                ? ['available' => EscolaImportFile::available($round)]
                : null,
            // Unterschriebene Entscheide je Klasse (#732)
            'signed_decisions' => $export !== null && $shows('signed_decisions.export') && $shows('transition_students.read_personal'),
            'transfer' => $transfer,
            // Vergleich der Dateien (#644): nur Spaltennamen, keine Werte
            'fields' => $compare ? [
                DataTransfers::LIST => array_map(fn (string $name): array => ['name' => $name, 'sensitive' => false, 'empty' => false], $round !== null ? PlacementExport::columns($round) : []),
                DataTransfers::CMI => EscolaImportFile::fields('cmi'),
                DataTransfers::ESCOLA => EscolaImportFile::fields('escola'),
            ] : null,
            'checklist' => $round !== null && $export !== null
                ? ClosingChecklist::points($round, $export, $transfer['state'], $user)
                : null,
            'closing' => $round !== null ? $this->closing($round) : null,
            // Angaben der Kinder nach der Frist gelöscht: Dateien und Kontrolle haben keinen Inhalt mehr
            'data_deleted' => $round !== null && StatisticsArchive::exists($round)
                && ! TransitionStudent::query()->where('transition_round_id', $round->id)->exists(),
        ]);
    }

    /**
     * Was der Abschluss auslöst (#645): offene Formulare und laufende Unterschriften als Zahl, Löschtermine aus RetentionDates.
     *
     * @return array<string, int|string|null>
     */
    private function closing(TransitionRound $round): array
    {
        return [
            'open_students_count' => $round->openStudentsCount(HouseSight::everyone()),
            'running_signatures_count' => SignatureWorkflow::runningCount($round, HouseSight::everyone()),
            'work_deleted_on' => RetentionDates::roundDue($round)->toDateString(),
            // mit den Arbeitsständen gehen auch die Klassenlehrpersonen der Sek (Auflage 1923): danach ist die Spalte «LP» der CMI-Datei leer (#870)
            'class_teachers' => match (true) {
                ClassTeachers::of($round)->names() !== [] => 'present',
                RetentionDates::roundDue($round)->isPast() => 'deleted',
                default => 'none',
            },
            'special_needs_deleted_on' => RetentionDates::specialNeedsDue($round)->toDateString(),
            'personal_deleted_on' => RetentionDates::personalDue($round)->toDateString(),
            // Der Abschluss löscht die Zugänge der Eltern, auch mitten in der Mitteilung der Klassen (#739)
            'class_announcement_until' => ClassAnnouncement::endsOn($round),
            'primary_access_ends_on' => PrimaryAccessEnd::endsOn($round)->toDateString(),
        ];
    }
}
