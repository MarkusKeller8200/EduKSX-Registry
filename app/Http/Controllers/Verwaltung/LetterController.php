<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Documents\DocumentTemplateCatalog;
use App\Documents\Letters;
use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Transition\CurrentRound;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Übertritt › Briefe (#579): die Briefe einer Einschulung als Word oder PDF herunterladen, mit den fehlenden Angaben.
 * Recht `transition_rounds.write` (Route). Nichts wird gespeichert oder versendet; keine Angaben zu Kindern.
 */
class LetterController extends Controller
{
    public function index(Request $request): Response
    {
        $rounds = TransitionRound::query()->orderByDesc('school_year_start')->get();
        $selected = $request->query('einschulung');
        $round = (is_string($selected) ? $rounds->firstWhere('id', $selected) : null) ?? CurrentRound::find();
        $letters = [];
        foreach ($round === null ? [] : array_keys(DocumentTemplateCatalog::LETTERS) as $key) {
            [$label, $recipients] = DocumentTemplateCatalog::LETTERS[$key];
            $problems = Letters::problems($round, $key);
            // fehlende Kontakte erfasst man auf der Einschulung unter «Planung bestätigen»
            $contacts = array_filter($problems['missing'], fn (string $label): bool => str_starts_with($label, 'Verantwortung '));
            $letters[] = ['key' => $key, 'label' => $label, 'recipients' => $recipients, 'contacts_missing' => $contacts !== []] + $problems;
        }

        return Inertia::render('verwaltung/briefe', [
            'rounds' => $rounds->map(fn (TransitionRound $r): array => ['id' => $r->id, 'name' => $r->name])->values()->all(),
            'round' => $round !== null ? ['id' => $round->id, 'name' => $round->name] : null,
            'letters' => $letters,
            'can_edit_template' => AccountRights::granted($request->user(), 'settings.write'),
        ]);
    }

    public function download(Letters $letters, TransitionRound $round, string $key, string $format): HttpResponse
    {
        return response($letters->bytes($round, $key, $format), 200, [
            'Content-Type' => Letters::FORMATS[$format],
            'Content-Disposition' => 'attachment; filename="'.Letters::filename($round, $key, $format).'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
