<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Transition\CurrentRound;
use App\Transition\Overview\ScheduleView;
use App\Transition\RoundStatus;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Überblick › Terminplan der Verwaltung Sek (#564): alle Termine einer Einschulung und die Ferien, nur lesend. Die
 * internen Hinweise (#573) und der Link zum Bearbeiten erscheinen nur mit `transition_rounds.write`.
 */
class ScheduleController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $rounds = TransitionRound::query()->orderByDesc('school_year_start')->get();
        $selected = $request->query('einschulung');
        $round = is_string($selected) ? $rounds->firstWhere('id', $selected) : null;
        $round ??= CurrentRound::find();
        // Hinweise hängen am Recht, nicht am Schreibschutz der Einschulung (Auflage 1572)
        $notes = AccountRights::granted($request->user(), 'transition_rounds.write');
        $write = $notes && $round !== null && $round->status !== RoundStatus::Closed;

        return Inertia::render('ueberblick/terminplan', [
            'area' => 'sek',
            'rounds' => $rounds->map(fn (TransitionRound $r): array => ['id' => $r->id, 'name' => $r->name])->values()->all(),
            'round' => $round !== null ? ['id' => $round->id, 'name' => $round->name] : null,
            'entries' => $round !== null ? ScheduleView::all($round, $notes) : [],
            'notes' => $notes,
            'holidays' => ScheduleView::holidays(),
            'sheet' => $round !== null ? ScheduleView::sheet($round) : null,
            'edit_url' => $write ? route('verwaltung.runden.show', $round, false) : null,
        ]);
    }
}
