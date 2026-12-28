<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Access\HouseSight;
use App\Http\Controllers\Controller;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\User;
use App\Signature\DigitalSignature;
use App\Statistics\StatisticsArchive;
use App\Support\Features;
use App\Transition\Access\TransitionProposals;
use App\Transition\Assistant\Assistant;
use App\Transition\Assistant\StepState;
use App\Transition\Assistant\TaskStatus;
use App\Transition\Deadline;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Process\ConversationAppointments;
use App\Transition\Reminders;
use App\Transition\RoundStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Bereich «Zuteilung» der Verwaltung Sek (#192, Paket Z1 aus #189; Entscheid D1: die KLP führt ZE1/ZE2, die Sek
 * überwacht). Cockpit mit den Aufgaben der Zuteilung in der laufenden Einschulung (#758) und feste Menüadressen, die auf
 * die bestehenden Seiten der Einschulung weiterleiten. Speichert nichts ausser der gewählten Einschulung in der
 * Sitzung. Recht transition_rounds.read; die Zielseiten prüfen ihr eigenes Recht, das Menü zeigt einen Eintrag nur mit
 * diesem Recht (Auflage 600). Stand nur als Zahlen aus dem Assistenten (Auflage 242: ZE2/Schulpflege nur mit
 * placement_decisions.read_sensitive).
 */
class AllocationController extends Controller
{
    private const SESSION = 'zuteilung.einschulung';

    /** Schritte des Assistenten, die zur Zuteilung gehören (Reihenfolge wie im Ablauf). */
    public const STEPS = [
        'invite_teachers',
        'parent_conversations',
        'submit_classes',
        'review_forms',
        'plan_second_decision',
        'appeals_and_requests',
        'school_assignment',
    ];

    /** Menüadresse → Seite der Einschulung (mit Sprungmarke). */
    private const TARGETS = [
        'klassen' => 'klassen',
        'pruefliste' => 'pruefliste',
        'ze1' => 'pruefstand',
        'ze2' => 'ze2',
        'ze2-lehrpersonen' => 'ze2?reiter=lehrpersonen',
        'ze2-anfragen' => 'ze2?reiter=anfragen',
        'schulpflege' => 'schulpflege',
        'wuensche' => 'zuteilungswuensche',
    ];

    /**
     * Weitere Seiten der laufenden Einschulung mit eigenem Menüpunkt (Vorbereitung, Klasseneinteilung, Escola). Ein
     * Ziel mit «/» am Anfang ist eine ganze Adresse, darin steht {round} für die Einschulung.
     */
    public const ROUND_TARGETS = [
        // «Vorbereitung und Planung» (#619): die Einschulung selbst
        'planung' => '/verwaltung/einschulungen/{round}',
        'ablauf' => 'ablauf',
        'import' => 'import',
        'sek-klassen' => 'sek-klassen',
        'schulhaus-regeln' => 'schulhaus-regeln',
        'klasseneinteilung' => 'klasseneinteilung',
        'klassenplaner' => 'klasseneinteilung/planer',
        'einteilung-stand' => 'klasseneinteilung/uebersicht',
        'escola-sammellauf' => '/verwaltung/escola/einschulungen/{round}/sammellauf',
        // Elternzugänge (#224 E1c): nur mit eingeschaltetem Elternzugang (sonst 404)
        'elternzugaenge' => 'elternzugaenge',
        // Meldungen der Eltern (#225 E2): nur mit eingeschaltetem Elternzugang (sonst 404)
        'elternmeldungen' => 'elternmeldungen',
        // Vorgeschlagene Zugänge (#510): nur mit eingeschalteten Zugängen über EduKSX-Ident (sonst 404)
        'vorschlaege' => 'vorschlaege',
    ];

    public function index(Request $request, Assistant $assistant, Reminders $reminders): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }
        $rounds = self::runningRounds();

        $chosen = $request->query('einschulung');
        if (is_string($chosen) && $chosen !== '') {
            $round = $rounds->firstWhere('id', $chosen);
            if ($round === null) {
                return redirect()->route('verwaltung.zuteilung.index');
            }
            $request->session()->put(self::SESSION, $round->id);

            return redirect()->route('verwaltung.zuteilung.index');
        }

        $round = self::current($request, $rounds);
        // Übertrittsdaten gelöscht oder in Löschung: Hinweis statt Zahlen aus dem Restbestand (#669, Auflage 2151)
        $archived = $round !== null && StatisticsArchive::exists($round) ? $round->id : null;
        if ($archived !== null) {
            $round = null;
        }
        $sight = HouseScope::sight($user, 'transition_rounds.read');
        $tasks = [];
        if ($round !== null) {
            $tasks = $assistant->cockpit($assistant->snapshot($round, $user), self::STEPS);
        }

        return Inertia::render('verwaltung/zuteilung/index', [
            'round' => $round === null ? null : [
                'id' => $round->id,
                'name' => $round->name,
                'status' => $round->status->value,
                'status_label' => $round->statusLabel(),
            ],
            'archived' => $archived,
            'rounds' => $rounds->map(fn (TransitionRound $r): array => ['id' => $r->id, 'school_year' => $r->schoolYearLabel('lang')])->values()->all(),
            'tasks' => $tasks,
            // Gespräche planen (#198): nur die Zahl geplanter Zuteilungsgespräche, keine Namen, keine Termine
            'planned_talks' => $round === null ? null : ConversationAppointments::plannedCount($round, $sight),
            // fehlende Unterschriften der Eltern je Klasse (#326, U69): nur Zahlen, keine Namen
            'signatures' => $round === null ? null : $this->signatureProps($round, $reminders, $sight),
            'can_remind' => AccountRights::has($user, 'invitations.write'),
        ]);
    }

    /**
     * Unterschriften der Eltern je Klasse (#326, #758): nur Zahlen (Auflage 1240). `blocked` = warum keine Erinnerung möglich ist.
     *
     * @return array{due_on: string|null, blocked: string|null, missing: int, paper_hint: string, classes: list<array{id: string, name: string, school: string, students: int, signed: int, missing: int, total: int, status: string|null, status_label: string|null}>}
     */
    private function signatureProps(TransitionRound $round, Reminders $reminders, HouseSight $sight): array
    {
        $counts = $reminders->missingSignatures($round, $sight);
        $due = $round->signatures_due_on;
        $overdue = $due !== null && Deadline::passed($due);
        $dueSoon = $due !== null && Deadline::soon($due);
        $rows = [];
        foreach (TransitionClass::query()->whereIn('id', array_keys($counts))->with('school')->withCount(['students' => $sight->counts()['students']])->get() as $class) {
            ['missing' => $missing, 'total' => $total] = $counts[$class->id];
            $signed = $total - $missing;
            $state = match (true) {
                $missing === 0 => StepState::Done,
                $signed > 0 => StepState::Running,
                default => StepState::Open,
            };
            // ohne Kinder, die eine Unterschrift brauchen, gibt es keinen Stand
            $status = $total === 0 ? null : TaskStatus::of($state, $overdue, $dueSoon, false);
            $rows[] = [
                'id' => $class->id,
                'name' => $class->name,
                'school' => $class->school->name,
                'students' => (int) $class->getAttribute('students_count'),
                'signed' => $signed,
                'missing' => $missing,
                'total' => $total,
                'status' => $status?->value,
                'status_label' => $status?->label(),
            ];
        }
        usort($rows, fn (array $a, array $b): int => [$a['school'], $a['name']] <=> [$b['school'], $b['name']]);

        return [
            'due_on' => $due?->toDateString(),
            'blocked' => $reminders->signaturesBlocked($round),
            'missing' => array_sum(array_column($rows, 'missing')),
            'paper_hint' => DigitalSignature::paperHint(),
            'classes' => $rows,
        ];
    }

    /** Feste Menüadresse (z. B. /verwaltung/zuteilung/ze2) → Seite der laufenden Einschulung. */
    public function go(Request $request, string $part): RedirectResponse
    {
        $target = self::TARGETS[$part] ?? null;
        $round = self::current($request, self::runningRounds());
        if ($target === null || $round === null) {
            return redirect()->route('verwaltung.zuteilung.index');
        }

        return redirect('/verwaltung/einschulungen/'.$round->id.'/'.$target);
    }

    /** Feste Menüadresse (z. B. /verwaltung/einschulung/ablauf) → Seite der laufenden Einschulung. */
    public function goRound(Request $request, string $part): RedirectResponse
    {
        $target = self::ROUND_TARGETS[$part] ?? null;
        abort_if(in_array($part, ['elternzugaenge', 'elternmeldungen'], true) && ! ParentAccessService::enabled(), 404);
        abort_if($part === 'vorschlaege' && ! TransitionProposals::visible(), 404);
        // ruhender Bereich (#344): keine Weiterleitung auf eine Adresse, die es nicht gibt
        abort_if(in_array($part, ['klasseneinteilung', 'klassenplaner', 'einteilung-stand'], true) && ! Features::classAssignment(), 404);
        abort_if($part === 'escola-sammellauf' && ! Features::escolaTransfer(), 404);
        $round = self::current($request, self::runningRounds());
        if ($target === null || $round === null) {
            return redirect('/verwaltung/einschulungen');
        }
        if (str_starts_with($target, '/')) {
            return redirect(str_replace('{round}', $round->id, $target));
        }

        return redirect('/verwaltung/einschulungen/'.$round->id.'/'.$target);
    }

    /** Einschulung, zu der die festen Menüadressen führen (z. B. für die Anzahl offener Meldungen im Menü, #658). */
    public static function menuRound(Request $request): ?TransitionRound
    {
        return self::current($request, self::runningRounds());
    }

    /** @return Collection<int, TransitionRound> offene Einschulungen, ohne offene die vorbereiteten; neueste zuerst */
    private static function runningRounds(): Collection
    {
        $rounds = TransitionRound::query()
            ->where('status', '!=', RoundStatus::Closed->value)
            ->orderByDesc('school_year_start')
            ->orderByDesc('created_at')
            ->get();
        $open = $rounds->filter(fn (TransitionRound $r): bool => $r->status === RoundStatus::Open)->values();

        return $open->isNotEmpty() ? $open : $rounds;
    }

    /**
     * Gewählte Einschulung aus der Sitzung, sonst die neueste laufende (offene, ohne offene die vorbereitete).
     *
     * @param  Collection<int, TransitionRound>  $rounds
     */
    private static function current(Request $request, Collection $rounds): ?TransitionRound
    {
        $chosen = $request->session()->get(self::SESSION);
        if (is_string($chosen)) {
            $round = $rounds->firstWhere('id', $chosen);
            if ($round instanceof TransitionRound) {
                return $round;
            }
        }

        return $rounds->first();
    }
}
