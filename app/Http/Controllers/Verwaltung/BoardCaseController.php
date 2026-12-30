<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Access\HouseSight;
use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Process\BoardCases;
use App\Transition\Process\Referrals;
use App\Transition\ReadLog;
use App\Transition\SchoolModel;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Schulpflege und Rekurse einer Einschulung (#706, U92): Verfahrensverlauf je Kind. Recht
 * placement_decisions.read_sensitive (Route), mit Leseprotokoll; Erfassen und alles zur Anhörung nur mit
 * placement_decisions.board_write (Auflage 639). Gespeichert wird über BoardDecisionController und BoardHearingController.
 */
class BoardCaseController extends Controller
{
    public function index(Request $request, TransitionRound $round): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }
        $sight = HouseScope::sight($user, 'placement_decisions.read_sensitive');
        $write = AccountRights::granted($user, 'placement_decisions.board_write');

        $cases = BoardCases::forRound($round, $sight, $write, $user);

        return Inertia::render('verwaltung/runden/schulpflege', [
            'round' => ['id' => $round->id, 'name' => $round->name],
            'rounds' => TransitionRound::query()->orderByDesc('school_year_start')->get()
                ->map(fn (TransitionRound $r): array => ['id' => $r->id, 'school_year' => $r->schoolYearLabel('lang')])->values()->all(),
            'cases' => $cases,
            'referrals' => self::referrals($round, $sight, array_column($cases, 'id')),
            'can_write' => $write,
            'places' => $write ? BoardCases::places($round, $sight) : [],
            // Sek-Modell der Einschulung (#124): Abteilungen, Niveaufächer und Stufen für die Auswahl
            'school_model' => SchoolModel::fromRound($round)->props(),
        ]);
    }

    /**
     * Frist 30. April (#828, #829): Anzahl offener Entscheide und Überweisungen, dazu Kinder mit Lücken oder Widersprüchen, mit
     * Leseprotokoll (Auflage 2430).
     *
     * @param  array<int, mixed>  $logged  IDs, die mit den Fällen schon protokolliert sind
     * @return array{deadline: string, passed: bool, soon: bool, undecided: int, talked: int, open: int, late: int, agreed_late: list<array{id: string, name: string, class: string}>, clarify: list<array{id: string, name: string, class: string, reasons: list<string>}>}
     */
    private static function referrals(TransitionRound $round, HouseSight $sight, array $logged): array
    {
        $overview = Referrals::overview($round, $sight);
        $ids = array_values(array_diff(
            [...array_map(fn (array $c): string => $c['student']->id, $overview['clarify']), ...array_map(fn (TransitionStudent $s): string => $s->id, $overview['agreed_late'])],
            $logged,
        ));
        if ($ids !== []) {
            ReadLog::placementDecisions('list', $ids, $round->id);
        }

        $child = fn (TransitionStudent $s): array => ['id' => $s->id, 'name' => $s->given_name.' '.$s->family_name, 'class' => $s->className()];

        return [
            'deadline' => $overview['deadline']->toDateString(),
            'agreed_late' => array_map($child, $overview['agreed_late']),
            'clarify' => array_map(fn (array $c): array => $child($c['student']) + ['reasons' => $c['reasons']], $overview['clarify']),
        ] + $overview;
    }
}
