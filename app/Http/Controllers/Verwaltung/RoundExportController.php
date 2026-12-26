<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Transition\CurrentRound;
use App\Transition\Export\EscolaImportFile;
use App\Transition\Export\PlacementExport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Übertritt › Abschluss und Export (#572): die Exporte einer Einschulung (#116, #142), nur Zahlen. Die Route verlangt
 * die Rechte beider Abschnitte (transition_students.export und placement_decisions.read_sensitive); die Downloads
 * prüfen ihre Rechte selbst.
 */
class RoundExportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $rounds = TransitionRound::query()->orderByDesc('school_year_start')->get();
        $selected = $request->query('einschulung');
        $round = is_string($selected) ? $rounds->firstWhere('id', $selected) : null;
        $round ??= CurrentRound::find();
        $shows = fn (string $ability): bool => AccountRights::has($request->user(), $ability);

        return Inertia::render('verwaltung/abschluss', [
            'rounds' => $rounds->map(fn (TransitionRound $r): array => ['id' => $r->id, 'name' => $r->name])->values()->all(),
            'round' => $round !== null ? ['id' => $round->id, 'name' => $round->name, 'status_label' => $round->statusLabel()] : null,
            // Export der eingeteilten Lernenden (#116): nur Zahlen, nur mit beiden Rechten (Auflage 275)
            'export' => $round !== null && AccountRights::granted($request->user(), 'transition_students.export', 'placement_decisions.read_sensitive')
                ? PlacementExport::count($round)
                : null,
            // Importdateien für CMI und Escola (#142): nur ob verfügbar (Klasseneinteilung abgeschlossen), nur mit allen Rechten der Route
            'escola_file' => $round !== null && ! $round->isHeld() && $shows('transition_students.export') && $shows('transition_students.export_ahv_sensitive') && $shows('transition_students.export_special_details') && $shows('student_languages.export_protected') && $shows('student_origins.export_protected') && $shows('placement_decisions.read_sensitive') && $shows('transition_students.read_personal')
                ? ['available' => EscolaImportFile::available($round)]
                : null,
        ]);
    }
}
