<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Demo\DemoMode;
use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Assistant\Assistant;
use App\Transition\Calendar\ScheduleSubscriptions;
use App\Transition\CurrentRound;
use App\Transition\Overview\ScheduleSteps;
use App\Transition\Overview\ScheduleView;
use App\Transition\Process\RoundSchedule;
use App\Transition\RoundStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Überblick › Terminplan der Verwaltung Sek (#564, #665): alle Termine einer Einschulung, die Ferien, der zugehörige Schritt
 * im Ablauf und die Terminprüfung (#666). Gleiche Daten wie «Vorbereitung und Planung»; bearbeitet wird über dieselben
 * Aktionen. Interne Hinweise (#573) und Bearbeiten nur mit `transition_rounds.write`.
 */
class ScheduleController extends Controller
{
    public function __invoke(Request $request, Assistant $assistant): Response
    {
        $rounds = TransitionRound::query()->orderByDesc('school_year_start')->get();
        $selected = $request->query('einschulung');
        $round = is_string($selected) ? $rounds->firstWhere('id', $selected) : null;
        $round ??= CurrentRound::find();
        // Hinweise hängen am Recht, nicht am Schreibschutz der Einschulung (Auflage 1572)
        $notes = AccountRights::granted($request->user(), 'transition_rounds.write');
        $user = $request->user();
        $write = $notes && $round !== null && $round->status !== RoundStatus::Closed;

        return Inertia::render('ueberblick/terminplan', [
            'area' => 'sek',
            'rounds' => $rounds->map(fn (TransitionRound $r): array => ['id' => $r->id, 'name' => $r->name])->values()->all(),
            'round' => $round !== null ? ['id' => $round->id, 'name' => $round->name] : null,
            'entries' => $round !== null ? ScheduleView::all($round, $notes) : [],
            'notes' => $notes,
            'holidays' => ScheduleView::holidays($round),
            'sheet' => $round !== null ? ScheduleView::sheet($round) : null,
            'steps' => $round !== null && $user instanceof User ? (object) ScheduleSteps::for($assistant->steps($assistant->snapshot($round, $user)), $round) : (object) [],
            'checks' => $round !== null ? RoundSchedule::checks($round) : [],
            // Kalenderabo der angemeldeten Person (#667); die Adresse nur direkt nach dem Erstellen
            'subscription' => $user instanceof User ? [
                'offered' => ! DemoMode::enabled(),
                'created_at' => ScheduleSubscriptions::of($user)?->created_at->toIso8601String(),
                'url' => $request->session()->get(ScheduleSubscriptionController::FLASH),
                'pause_days' => ScheduleSubscriptions::PAUSE_DAYS,
            ] : null,
            'edit_url' => $write ? route('verwaltung.runden.show', $round, false) : null,
            'editing' => $write ? [
                'lock_version' => $round->lock_version,
                'dates' => array_map(
                    fn (string $field): ?string => $round->getAttribute($field) instanceof Carbon ? $round->getAttribute($field)->toDateString() : null,
                    array_combine(RoundSchedule::noteKeys(), RoundSchedule::noteKeys()),
                ),
                'notes' => (object) RoundSchedule::notes($round),
            ] : null,
        ]);
    }
}
