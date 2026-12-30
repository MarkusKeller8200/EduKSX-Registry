<?php

namespace App\Transition\Process;

use App\Access\HouseSight;
use App\Models\PlacementDecision;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\Assistant\TeacherChecklist;
use App\Transition\Deadline;
use App\Transition\ParentConsent;
use Illuminate\Support\Carbon;

/**
 * Gesetzliche Frist für Einigung oder Aktenüberweisung (#828, #829, U155): Bis Ende April des Übertrittsjahrs einigen sich die Beteiligten,
 * sonst überweist die Schulleitung die Akten der Schulpflege (§ 34 Abs. 2 und § 39 Abs. 3 VSV). Erledigt ist sie nur mit der Einigung oder dem
 * Datum der tatsächlichen Überweisung, nie mit einem Gespräch oder einem Termin. Der Entscheid der Schulpflege fällt später und zählt hier
 * nicht. Alles berechnet, nichts sperrt: Nach der Frist lässt sich weiter erfassen. Nur mit placement_decisions.read_sensitive verwenden (Auflage 2430).
 */
final class Referrals
{
    public const BASIS = '§ 34 Abs. 2 VSV';

    /** Noch nicht überwiesen: Frist läuft, nähert sich, ist vorbei; überwiesen: rechtzeitig, verspätet */
    public const OPEN = 'open';

    public const SOON = 'soon';

    public const OVERDUE = 'overdue';

    public const DONE = 'done';

    public const LATE = 'late';

    /** Solange die Schulpflege nicht entschieden hat, sind Lücken und Widersprüche zu klären */
    private const CLARIFY = [StudentStage::AgreedFirst, StudentStage::AgreedSecond, StudentStage::BoardRequested, StudentStage::BoardReferred];

    /** Letzter Tag der Frist, 30. April des Jahres, in dem das Kind übertritt */
    public static function deadline(TransitionRound $round): Carbon
    {
        return Carbon::create($round->school_year_start, 4, 30)->startOfDay();
    }

    /** Stand der Überweisung eines Falls; null, wenn die Eltern einverstanden sind oder das Formular noch offen ist. */
    public static function state(TransitionStudent $student, Carbon $deadline): ?string
    {
        if (! StudentStage::of($student, true)->needsBoard()) {
            return null;
        }
        $referred = BoardDecisionService::decision($student)?->referred_on;

        return match (true) {
            $referred !== null => Deadline::passed($deadline, $referred->copy()->startOfDay()) ? self::LATE : self::DONE,
            Deadline::passed($deadline) => self::OVERDUE,
            Deadline::soon($deadline) => self::SOON,
            default => self::OPEN,
        };
    }

    /** Stand als Satz, ohne Namen */
    public static function label(string $state, Carbon $deadline): string
    {
        $date = $deadline->format('d.m.Y');

        return match ($state) {
            self::OVERDUE => 'Überweisung überfällig, Frist war der '.$date,
            self::SOON => 'Überweisung bis '.$date.', Frist nähert sich',
            self::OPEN => 'Überweisung bis '.$date,
            self::LATE => 'Verspätet überwiesen, Frist war der '.$date,
            default => 'Bis '.$date.' überwiesen',
        };
    }

    /**
     * Was bei einem Kind mit Zweitgespräch vor dem weiteren Vorgehen zu klären ist (#829). Nur Hinweise: Nichts davon gilt als Zustimmung,
     * und nichts sperrt die Überweisung.
     *
     * @return list<string>
     */
    public static function clarify(TransitionStudent $student, Carbon $deadline): array
    {
        /** @var array<int, PlacementDecision> $decisions */
        $decisions = $student->placementDecisions->keyBy('stage')->all();
        $second = $decisions[2] ?? null;
        $referred = ($decisions[3] ?? null)?->referred_on;
        $stage = StudentStage::of($student, true);
        if (($second === null && $referred === null) || ! in_array($stage, self::CLARIFY, true)) {
            return [];
        }
        $agreed = in_array($stage, [StudentStage::AgreedFirst, StudentStage::AgreedSecond], true);

        return array_values(array_filter([
            $second === null ? 'Überwiesen, aber kein Zuteilungsentscheid 2 erfasst' : null,
            $second !== null && $second->parent_consent === null ? 'Erklärung der Eltern zum Zuteilungsentscheid 2 fehlt' : null,
            $stage === StudentStage::AgreedFirst && $second !== null ? 'Eltern schon mit dem Zuteilungsentscheid 1 einverstanden, trotzdem ein Zuteilungsentscheid 2 erfasst' : null,
            $stage === StudentStage::AgreedSecond && $second?->parents_declared_on === null && Deadline::passed($deadline) ? 'Datum der Einigung fehlt, rechtzeitig oder verspätet ist offen' : null,
            $agreed && $referred !== null ? 'Eltern einverstanden, trotzdem an die Schulpflege überwiesen' : null,
            $referred !== null && $second?->conversation_held_on !== null && $referred->lt($second->conversation_held_on) ? 'Überweisung liegt vor dem Zweitgespräch' : null,
            TeacherChecklist::signed($student) ? null : 'Unterschrift auf einem Entscheid fehlt',
        ]));
    }

    /**
     * Überblick einer Einschulung: Anzahl je Stand und Kinder, bei denen etwas zu klären ist. `undecided` zählt auch Kinder ohne
     * abgeschlossenes Formular, ohne zu sagen, was darin steht; `talked` davon jene mit geführtem Zweitgespräch. `agreed_late` nennt
     * Einigungen nach der Frist, sie sind keine Fälle der Schulpflege und sonst nirgends sichtbar.
     *
     * @return array{deadline: Carbon, passed: bool, soon: bool, undecided: int, talked: int, open: int, late: int, agreed_late: list<TransitionStudent>, clarify: list<array{student: TransitionStudent, reasons: list<string>}>}
     */
    public static function overview(TransitionRound $round, HouseSight $sight): array
    {
        $deadline = self::deadline($round);
        $counts = ['undecided' => 0, 'talked' => 0, 'open' => 0, 'late' => 0];
        $clarify = [];
        $agreedLate = [];
        $students = $sight->students(TransitionStudent::query())->where('transition_round_id', $round->id)->entering()
            ->with(['transitionClass', 'form', 'placementDecisions'])->orderBy('family_name')->orderBy('given_name')->get();
        // Unterschriften braucht nur, wer ein Zweitgespräch oder eine Überweisung hat
        $students->filter(fn (TransitionStudent $s): bool => $s->placementDecisions->contains(fn (PlacementDecision $d): bool => $d->stage > 1))
            ->load(['signatureRequests', 'onsiteSignatures', 'guardians']);
        foreach ($students as $student) {
            $student->setRelation('round', $round);
            $state = self::state($student, $deadline);
            if (in_array(StudentStage::of($student, true), [StudentStage::Open, StudentStage::Draft], true)) {
                $counts['undecided']++;
                $counts['talked'] += (int) $student->placementDecisions->contains(fn (PlacementDecision $d): bool => $d->stage === 2 && $d->conversation_held_on !== null);
            } elseif (in_array($state, [self::OPEN, self::SOON, self::OVERDUE], true)) {
                $counts['open']++;
            } elseif ($state === self::LATE) {
                $counts['late']++;
            } elseif (self::agreedLate($student, $deadline)) {
                $counts['late']++;
                $agreedLate[] = $student;
            }
            $reasons = self::clarify($student, $deadline);
            if ($reasons !== []) {
                $clarify[] = ['student' => $student, 'reasons' => $reasons];
            }
        }

        return ['deadline' => $deadline, 'passed' => Deadline::passed($deadline), 'soon' => Deadline::soon($deadline), ...$counts,
            'agreed_late' => $agreedLate, 'clarify' => $clarify];
    }

    /** Einigung erst nach der Frist: Datum der Erklärung der Eltern im Entscheid, dem sie zugestimmt haben */
    private static function agreedLate(TransitionStudent $student, Carbon $deadline): bool
    {
        $agreed = $student->placementDecisions->first(fn (PlacementDecision $d): bool => $d->stage < 3 && $d->parent_consent === ParentConsent::Agreed->value);

        return $agreed?->parents_declared_on !== null && Deadline::passed($deadline, $agreed->parents_declared_on->copy()->startOfDay());
    }
}
