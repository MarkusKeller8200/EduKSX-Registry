<?php

namespace App\Transition\Process;

use App\Access\HouseSight;
use App\Mail\BoardHearingInvitationMail;
use App\Models\BoardHearing;
use App\Models\PlacementDecision;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\ReadLog;
use App\Transition\SchoolModel;
use App\Transition\StudentView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Verfahren vor der Schulpflege je Kind (#706, U92): Verlauf in festen Schritten von der Überweisung bis zum
 * Rekursentscheid, dazu die massgebende Abteilung. Berechnet aus der Stufe 3 (placement_decisions) und dem
 * Anhörungstermin, nichts davon wird gespeichert. Nur mit placement_decisions.read_sensitive verwenden (Auflagen 196, 266);
 * Angaben zur Anhörung zusätzlich nur mit placement_decisions.board_write (Auflage 639).
 */
final class BoardCases
{
    public const REFERRAL = 'referral';

    public const HEARING = 'hearing';

    public const DECISION = 'decision';

    public const NOTICE = 'notice';

    public const APPEAL = 'appeal';

    public const APPEAL_DECISION = 'appeal_decision';

    /** Stände, in denen die Schule oder die Rekursinstanz noch etwas zu tun hat (Anzahl im Menü) */
    private const OPEN = [StudentStage::BoardRequested, StudentStage::BoardReferred, StudentStage::BoardDecided, StudentStage::AppealPending];

    /**
     * Fälle einer Einschulung nach Namen, mit Leseprotokoll.
     *
     * @return list<array<string, mixed>>
     */
    public static function forRound(TransitionRound $round, HouseSight $sight, bool $hearings, User $viewer): array
    {
        $students = self::query($round, $sight)
            ->with(['transitionClass.school', 'form', 'placementDecisions', ...($hearings ? ['boardHearing', 'secondTalkPlan', 'guardians'] : [])])
            ->orderBy('family_name')->orderBy('given_name')->get()
            ->filter(fn (TransitionStudent $s): bool => StudentStage::of($s, true)->needsBoard())->values();
        $deadline = Referrals::deadline($round);
        ReadLog::placementDecisions('list', $students->pluck('id')->values()->all(), $round->id);

        $withoutAccess = $hearings ? BoardDecisionLetter::withoutAccess($students->pluck('id')->values()->all()) : collect();

        // Der Abschluss löscht die Vermerke zum Elternzugang: Danach ein allgemeiner Hinweis, ohne etwas aufzubewahren (#771)
        $general = $hearings ? ['letters_access_gone' => $round->isClosed() || $round->reopened_at !== null] : [];

        return array_values($students->map(fn (TransitionStudent $s): array => ($hearings && StudentView::contactsHidden($viewer, $s) ? ['decision_letters' => []] : []) + self::props($s, $hearings, $withoutAccess, $deadline) + $general
            // Briefe mit Kontaktangaben erstellt dann die Administration (#1012, Auflage 2523)
            + ($hearings ? ['contacts_hidden' => StudentView::contactsHidden($viewer, $s)] : []))->all());
    }

    /** Anzahl Fälle mit offenem Schritt, ohne Namen (Menü). */
    public static function openCount(TransitionRound $round, HouseSight $sight): int
    {
        return self::query($round, $sight)
            ->with(['form', 'placementDecisions'])->get()
            ->filter(fn (TransitionStudent $s): bool => in_array(StudentStage::of($s, true), self::OPEN, true))->count();
    }

    /**
     * Orte der geplanten Anhörungen dieser Einschulung als Vorschläge.
     *
     * @return list<string>
     */
    public static function places(TransitionRound $round, HouseSight $sight): array
    {
        return array_values(BoardHearing::query()->whereNotNull('place')
            ->whereIn('transition_student_id', $sight->idsIn($round->id))
            ->distinct()->orderBy('place')->pluck('place')->map(strval(...))->all());
    }

    /**
     * Gespeicherte Angaben der Stufe 3 für Anzeige und Formular, ohne Anhörung.
     *
     * @return array<string, mixed>
     */
    public static function values(?PlacementDecision $board): array
    {
        return [
            'lock_version' => $board->lock_version ?? 0,
            'referred_on' => $board?->referred_on?->toDateString(),
            // Nachweis der Überweisung (#829)
            'referral_responsible' => $board?->referral_responsible,
            'referral_responsible_label' => ReferralResponsible::tryFrom((string) $board?->referral_responsible)?->label(),
            'referral_recorded_on' => $board?->referral_recorded_at?->toDateString(),
            'decided_on' => $board?->decided_on?->toDateString(),
            'division' => $board?->division,
            // Anforderungsstufen je Niveaufach (#124): Werte für das Formular und Kurztext für die Anzeige
            'levels' => (object) ($board->levels ?? []),
            'levels_label' => SchoolModel::describe($board?->levels),
            'decision_reference' => $board?->decision_reference,
            'notified_on' => $board?->notified_on?->toDateString(),
            'appeal_filed_on' => $board?->appeal_filed_on?->toDateString(),
            'appeal_decided_on' => $board?->appeal_decided_on?->toDateString(),
            'appeal_outcome' => $board?->appeal_outcome,
            'appeal_outcome_label' => AppealOutcome::tryFrom((string) $board?->appeal_outcome)?->label(),
            'appeal_division' => $board?->appeal_division,
            'appeal_levels' => (object) ($board->appeal_levels ?? []),
            'appeal_levels_label' => SchoolModel::describe($board?->appeal_levels),
            'appeal_reference' => $board?->appeal_reference,
        ];
    }

    /**
     * @param  Collection<int, string>  $withoutAccess  Personen mit gesperrtem oder widerrufenem Elternzugang
     * @return array<string, mixed>
     */
    private static function props(TransitionStudent $student, bool $hearings, Collection $withoutAccess, Carbon $deadline): array
    {
        $referral = (string) Referrals::state($student, $deadline);
        $stage = StudentStage::of($student, true);
        $board = BoardDecisionService::decision($student);
        $steps = self::steps($board, $hearings, $hearings ? $student->boardHearing : null);
        $current = array_values(array_filter($steps, fn (array $s): bool => $s['state'] === 'current'))[0]['key'] ?? null;

        return [
            'id' => $student->id,
            'name' => $student->family_name.', '.$student->given_name,
            'display_name' => $student->given_name.' '.$student->family_name,
            'class' => $student->className(),
            'status' => $stage->value,
            'status_label' => $stage->label(),
            // gesetzliche Frist für die Überweisung (#828)
            'referral' => ['state' => $referral, 'label' => Referrals::label($referral, $deadline)],
            'steps' => $steps,
            'current_step' => $current,
            // Stand nur zum Erfassen: Er steigt auch mit einer festgehaltenen Anhörung (Auflage 1932)
            'board' => $hearings ? self::values($board) : array_diff_key(self::values($board), ['lock_version' => 0]),
            'placement' => EffectivePlacement::of($student)?->label(),
        ] + ($hearings ? self::hearingProps($student, $board) + [
            'decision_letters' => BoardDecisionLetter::recipients($student, $board, $withoutAccess),
        ] : []);
    }

    /**
     * Schritte in zeitlicher Folge. Stand: done, current (genau einer oder keiner), upcoming, skipped (entschieden, ohne
     * dass eine Anhörung festgehalten ist). `open`: lässt sich jetzt erfassen oder ändern.
     *
     * @return list<array{key: string, label: string, state: string, date: string|null, open: bool}>
     */
    public static function steps(?PlacementDecision $board, bool $hearings, ?BoardHearing $hearing = null): array
    {
        $referred = $board?->referred_on;
        $held = $board?->hearing_held_on;
        $decided = $board?->decided_on;
        $notified = $board?->notified_on;
        $filed = $board?->appeal_filed_on;
        $steps = [
            self::step(self::REFERRAL, $referred !== null ? 'An Schulpflege überwiesen' : 'An Schulpflege überweisen', $referred, true),
        ];
        if ($hearings) {
            $label = match (true) {
                $held !== null => 'Anhörung durchgeführt',
                $hearing !== null => 'Anhörung geplant',
                $board?->hearing_absence !== null => 'Keine Anhörung: '.HearingAbsence::from($board->hearing_absence)->label(),
                $decided !== null => 'Anhörung',
                default => 'Anhörung planen',
            };
            $steps[] = self::step(self::HEARING, $label, $held, $referred !== null, $held === null && $decided !== null ? 'skipped' : null);
        }
        $steps[] = self::step(self::DECISION, 'Entscheid der Schulpflege', $decided, $referred !== null);
        $steps[] = self::step(self::NOTICE, 'Eröffnung des Entscheids', $notified, $decided !== null);
        // Ein Rekurs ist freiwillig: ohne Eingang kein offener Schritt
        $steps[] = self::step(self::APPEAL, 'Rekurseingang', $filed, $decided !== null, $filed === null ? 'upcoming' : null);
        $steps[] = self::step(self::APPEAL_DECISION, 'Rekursentscheid', $board?->appeal_decided_on, $filed !== null, $filed === null ? 'upcoming' : null);

        // Der erste Schritt ohne Datum ist an der Reihe. Mit eingereichtem Rekurs zählt nur noch dessen Entscheid.
        $found = false;
        foreach ($steps as $i => $step) {
            if ($step['state'] !== '') {
                continue;
            }
            $current = ! $found && ($filed === null || $step['key'] === self::APPEAL_DECISION);
            $steps[$i]['state'] = $current ? 'current' : 'upcoming';
            $found = $found || $current;
        }

        return $steps;
    }

    /** @return array{key: string, label: string, state: string, date: string|null, open: bool} */
    private static function step(string $key, string $label, ?Carbon $date, bool $open, ?string $state = null): array
    {
        return ['key' => $key, 'label' => $label, 'state' => $state ?? ($date !== null ? 'done' : ''), 'date' => $date?->toDateString(), 'open' => $open];
    }

    /**
     * Anhörung (#203, U45): Termin, Eingeladene, Stand der Einladung; ohne Termin Vorschläge für Schulleitung und
     * Lehrperson Sek aus dem ZE2 bzw. der ZE2-Planung. Nur mit board_write und read_sensitive (Auflage 639).
     *
     * @return array<string, mixed>
     */
    private static function hearingProps(TransitionStudent $student, ?PlacementDecision $board): array
    {
        $hearing = $student->boardHearing;
        $defaults = null;
        if ($hearing === null) {
            /** @var PlacementDecision|null $second */
            $second = $student->placementDecisions->firstWhere('stage', 2);
            $plan = $student->secondTalkPlan;
            // aus dem ZE2, sonst die erfasste Schulleitung des Primarschulhauses; nie eine Adresse ausserhalb der Primarschule (#735)
            $fromSecond = $second !== null && PrimarySchoolHeads::allowsEmail($student, (string) $second->school_head_email);
            $head = $fromSecond ? null : PrimarySchoolHeads::reachable($student)->first();
            $defaults = [
                'school_head_name' => $head !== null ? $head->given_name.' '.$head->family_name : ($fromSecond ? (string) $second->school_head_name : ''),
                'school_head_email' => $head !== null ? $head->email : ($fromSecond ? (string) $second->school_head_email : ''),
                'secondary_teacher_name' => (string) ($second->secondary_teacher_name ?? $plan->secondary_teacher_name ?? ''),
                'secondary_teacher_email' => (string) ($second->secondary_teacher_email ?? $plan->secondary_teacher_email ?? ''),
            ];
        }

        return [
            // Schulleitung aus dem ZE2, verantwortlich für die Überweisung (#829)
            'referral_head' => $student->placementDecisions->firstWhere('stage', 2)?->school_head_name,
            'hearing' => $hearing === null ? null : [
                'lock_version' => $hearing->lock_version,
                'date' => $hearing->scheduled_at->format('Y-m-d'),
                'time' => $hearing->scheduled_at->format('H:i'),
                'place' => $hearing->place,
                'school_head_name' => $hearing->school_head_name,
                'school_head_email' => $hearing->school_head_email,
                'secondary_teacher_name' => $hearing->secondary_teacher_name,
                'secondary_teacher_email' => $hearing->secondary_teacher_email,
                'notified_at' => $hearing->notified_at?->toIso8601String(),
                'changed_since_notice' => $hearing->changedSinceNotice(),
                // genau die Einladung, die jetzt hinausginge (#864)
                'mail_values' => BoardHearingInvitationMail::for($hearing, $student, $hearing->changedSinceNotice())->previewValues(),
            ],
            // planen und einladen nur, solange überwiesen, nicht angehört und nicht entschieden
            'hearing_open' => BoardHearings::applies($student),
            'hearing_defaults' => $defaults,
            // Termin von früher mit der Schulleitung Sek (#735): vor der nächsten Einladung zu ändern
            'hearing_wrong_head' => $hearing !== null && BoardHearings::applies($student) && ! PrimarySchoolHeads::allowsEmail($student, $hearing->school_head_email),
            'hearing_held_on' => $board?->hearing_held_on?->toDateString(),
            // Entscheid ohne Anhörung: Grund (#830)
            'hearing_absence' => $board?->hearing_absence,
            // so steht das Kind in der Einladung (Auflage 638)
            'mail_child' => BoardHearingInvitationMail::childLabel($student->given_name, $student->family_name),
            'mail_school' => $student->schoolName(),
        ];
    }

    /** @return Builder<TransitionStudent> eintretende Kinder mit abgeschlossenem Formular und ZE2: vorher gibt es kein Verfahren */
    private static function query(TransitionRound $round, HouseSight $sight): Builder
    {
        return $sight->students(TransitionStudent::query())->where('transition_round_id', $round->id)->entering()
            ->whereHas('form', fn (Builder $q) => $q->whereNotNull('submitted_at'))
            ->whereHas('placementDecisions', fn (Builder $q) => $q->whereIn('stage', [2, 3]));
    }
}
