<?php

namespace App\Transition\Process;

use App\Jobs\SendBoardHearingInvitation;
use App\Models\BoardHearing;
use App\Models\PlacementDecision;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\ReadLog;
use App\Transition\RoundLock;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Anhörung vor der Schulpflege (#203, Paket Z8 aus #189, Entscheid U45, Datenschutz-Auflagen 637–639):
 *
 * - Ein Termin (Datum, Zeit, Ort) je Kind mit Stufe 3, solange die Schulpflege noch nicht entschieden hat; Kind tritt
 *   ein. Sobald der Entscheid der Schulpflege erfasst ist, wird der Termin gelöscht (Löschfrist, Auflage 637,
 *   BoardDecisionService::recordBoard); ein vorher gesetzter Entscheid lässt den Termin nur noch löschen.
 * - Einladung ohne Link an die Schulleitung der Primarschule und (falls erfasst) die Lehrperson Sek, je Empfänger:in ein Auftrag
 *   (SendBoardHearingInvitation), der den Zustand vor dem Versand erneut prüft. Adresse der
 *   Schulleitung nur aus den Domains der Schulgemeinde des Kindes (#735), jene der Lehrperson wie bei der ZE2-Planung. Kein Versand an die Eltern.
 * - Wie die Stufe 3 auch nach Abschluss der Einschulung (der Entscheid fällt im Mai/Juni); gleichzeitige Bearbeitung
 *   über lock_version (0 = noch kein Termin).
 * - Sicherheitsprotokoll board_hearing.* nur mit IDs und Anzahl, nie Termin, Ort, Namen oder Adressen.
 */
final class BoardHearings
{
    public const NOT_ELIGIBLE = 'Ein Anhörungstermin lässt sich nur planen, solange das Kind an die Schulpflege überwiesen ist und weder die Anhörung noch der Entscheid erfasst sind.';

    public const STALE = 'Der Anhörungstermin wurde inzwischen geändert. Bitte die Seite neu laden und erneut erfassen.';

    public const MISSING = 'Für dieses Kind ist kein Anhörungstermin erfasst.';

    public const WRONG_HEAD = 'Die Einladung geht an die Schulleitung der Primarschule. Bitte ihren Namen und ihre Adresse erfassen und den Termin speichern.';

    /**
     * Darf der Termin geplant und die Einladung gesendet werden? Stufe 3 mit Überweisung, Anhörung noch nicht
     * durchgeführt (#706), ohne Entscheid; Kind tritt ein. Die Relation placementDecisions sollte geladen sein.
     */
    public static function applies(TransitionStudent $student): bool
    {
        if ($student->not_entering_at !== null) {
            return false;
        }
        /** @var PlacementDecision|null $board */
        $board = $student->placementDecisions->firstWhere('stage', 3);

        return $board !== null && $board->referred_on !== null && $board->hearing_held_on === null && $board->decided_on === null;
    }

    /**
     * Termin speichern (validierte Angaben).
     *
     * @param  array{scheduled_at: Carbon, place: string|null, school_head_name: string, school_head_email: string, secondary_teacher_name: string|null, secondary_teacher_email: string|null}  $data
     *
     * @throws ValidationException nicht zulässig oder veralteter Stand
     */
    public function save(TransitionStudent $student, array $data, int $version): BoardHearing
    {
        try {
            $hearing = DB::transaction(function () use ($student, $data, $version): BoardHearing {
                $fresh = $this->lockStudent($student);
                if (! self::applies($fresh)) {
                    throw ValidationException::withMessages(['hearing' => self::NOT_ELIGIBLE]);
                }
                $hearing = BoardHearing::query()->where('transition_student_id', $fresh->id)->lockForUpdate()->first();
                if ($hearing === null) {
                    if ($version !== 0) {
                        throw ValidationException::withMessages(['lock_version' => self::STALE]);
                    }
                    $hearing = new BoardHearing;
                    // Stand 1 beim Anlegen: 0 heisst «noch kein Termin», ein zweites Fenster mit 0 verliert
                    $hearing->forceFill(['transition_student_id' => $fresh->id, 'lock_version' => 1]);
                } else {
                    $hearing->assertLockVersion($version);
                }
                $hearing->forceFill([
                    'scheduled_at' => $data['scheduled_at'],
                    'place' => $data['place'],
                    'school_head_name' => $data['school_head_name'],
                    'school_head_email' => $data['school_head_email'],
                    'secondary_teacher_name' => $data['secondary_teacher_name'],
                    'secondary_teacher_email' => $data['secondary_teacher_email'],
                ])->save();

                return $hearing;
            });
        } catch (StaleModel|UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['lock_version' => self::STALE]);
        }
        $this->log('board_hearing.saved', $hearing->id, $student);

        return $hearing;
    }

    /**
     * Termin löschen (auch nach dem Entscheid der Schulpflege).
     *
     * @throws ValidationException kein Termin oder veralteter Stand
     */
    public function delete(TransitionStudent $student, int $version): void
    {
        try {
            $id = DB::transaction(function () use ($student, $version): string {
                $hearing = BoardHearing::query()->where('transition_student_id', $student->id)->lockForUpdate()->first();
                if ($hearing === null) {
                    throw ValidationException::withMessages(['lock_version' => self::STALE]);
                }
                $hearing->assertLockVersion($version);
                $hearing->delete();

                return $hearing->id;
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => self::STALE]);
        }
        $this->log('board_hearing.deleted', $id, $student);
    }

    /**
     * Löschfrist (Auflage 637): Termin löschen, sobald der Entscheid der Schulpflege erfasst ist. Läuft in der
     * Transaktion, die den Entscheid speichert; das Protokoll schreibt die aufrufende Stelle danach (logDecided).
     *
     * @return string|null ID des gelöschten Termins, null ohne Termin
     */
    public static function purgeDecided(TransitionStudent $student): ?string
    {
        $hearing = BoardHearing::query()->where('transition_student_id', $student->id)->lockForUpdate()->first();
        if ($hearing === null) {
            return null;
        }
        $hearing->delete();

        return $hearing->id;
    }

    /** Protokoll zur Löschung nach dem Entscheid: nur IDs und Grund. */
    public static function logDecided(string $hearingId, TransitionStudent $student): void
    {
        SecurityLog::record('board_hearing.deleted', Organization::id(), [
            'hearing_id' => $hearingId,
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            'reason' => 'decided',
        ]);
    }

    /**
     * Brief «Einladung zur Anhörung» an die Eltern: nur Termin und Ort, ohne Gegenstand und ohne Beteiligte.
     *
     * @throws ValidationException kein Termin oder nicht mehr zulässig
     */
    public function letter(TransitionStudent $student): string
    {
        $hearing = BoardHearing::query()->where('transition_student_id', $student->id)->first();
        if ($hearing === null) {
            throw ValidationException::withMessages(['hearing' => self::MISSING]);
        }
        $student->loadMissing(['round', 'placementDecisions']);
        if (! self::applies($student)) {
            throw ValidationException::withMessages(['hearing' => self::NOT_ELIGIBLE]);
        }
        $content = ParentLetter::pdf(
            $student,
            'Einladung zur Anhörung',
            'Wir laden Sie zur Anhörung zum Übertritt von '.trim($student->given_name.' '.$student->family_name).' in die Sekundarschule ein.',
            ['Termin' => SecondTalkInvitation::scheduledLabel($hearing->scheduled_at), 'Ort' => $hearing->place ?? 'wird noch mitgeteilt'],
            'Ist der Termin nicht möglich, melden Sie sich bitte bei uns.',
        );
        // der Brief verrät das Verfahren: Leseprotokoll wie beim Zuteilungsentscheid
        ReadLog::placementDecisions('pdf', [$student->id], $student->transition_round_id);
        $this->log('board_hearing.letter', $hearing->id, $student);

        return $content;
    }

    /**
     * Einladung an Schulleitung und Lehrperson Sek in die Warteschlange stellen (Auflage 638).
     *
     * @return array{recipients: int, skipped: int} Anzahl Aufträge und übersprungene Adressen der Lehrperson (Domain nicht erlaubt)
     *
     * @throws ValidationException kein Termin, nicht zulässig oder keine Adresse der Primarschule
     */
    public function invite(TransitionStudent $student): array
    {
        RoundLock::assertNotHeld($student->round, 'hearing');
        try {
            $result = DB::transaction(function () use ($student): array {
                $fresh = $this->lockStudent($student);
                $hearing = BoardHearing::query()->where('transition_student_id', $fresh->id)->lockForUpdate()->first();
                if ($hearing === null) {
                    throw ValidationException::withMessages(['hearing' => self::MISSING]);
                }
                if (! self::applies($fresh)) {
                    throw ValidationException::withMessages(['hearing' => self::NOT_ELIGIBLE]);
                }
                // früher war hier auch die Schulleitung Sek möglich (#735): dann geht nichts hinaus, auch nicht an die Lehrperson
                if (! PrimarySchoolHeads::allowsEmail($fresh, $hearing->school_head_email)) {
                    throw ValidationException::withMessages(['hearing' => self::WRONG_HEAD]);
                }
                $recipients = [];
                $skipped = 0;
                foreach (self::addresses($hearing) as $role => $email) {
                    if (self::allows($role, $fresh, $email)) {
                        $recipients[] = $role;
                    } else {
                        $skipped++;
                    }
                }
                $repeated = $hearing->notified_at !== null;
                // «Angaben geändert» nur, wenn seit der letzten Einladung etwas geändert wurde
                $changed = $repeated && $hearing->changedSinceNotice();
                // Stand der Einladung = Stand nach diesem Speichern (jede Änderung erhöht lock_version)
                $hearing->forceFill(['notified_at' => now(), 'notified_version' => $hearing->lock_version + 1])->save();
                foreach ($recipients as $recipient) {
                    // Auftrag sendet nur, wenn der Termin beim Ausführen noch diesen Stand hat
                    SendBoardHearingInvitation::dispatch($hearing->id, $hearing->organization_id, $recipient, $changed, $hearing->lock_version)->afterCommit();
                }

                return ['hearing_id' => $hearing->id, 'recipients' => count($recipients), 'skipped' => $skipped, 'repeated' => $repeated];
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => self::STALE]);
        }
        SecurityLog::record('board_hearing.invited', Organization::id(), [
            'hearing_id' => $result['hearing_id'],
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            'recipients' => $result['recipients'],
            'skipped' => $result['skipped'],
            'repeated' => $result['repeated'],
        ]);

        return ['recipients' => $result['recipients'], 'skipped' => $result['skipped']];
    }

    /** Erlaubte Adresse: Schulleitung der Primarschule des Kindes, Lehrperson nur der Sek (Auflage 638) */
    public static function allows(string $role, TransitionStudent $student, string $email): bool
    {
        return $role === SendBoardHearingInvitation::SCHOOL_HEAD
            ? PrimarySchoolHeads::allowsEmail($student, $email) : SecondTalkPlanning::allowsSecondaryEmail($email);
    }

    /**
     * Eingeladene mit Adresse: Schulleitung immer, Lehrperson Sek nur, wenn erfasst.
     *
     * @return array<string, string> Rolle (SendBoardHearingInvitation::SCHOOL_HEAD|SECONDARY_TEACHER) → Adresse
     */
    public static function addresses(BoardHearing $hearing): array
    {
        $addresses = [SendBoardHearingInvitation::SCHOOL_HEAD => $hearing->school_head_email];
        if ($hearing->secondary_teacher_email !== null && $hearing->secondary_teacher_email !== '') {
            $addresses[SendBoardHearingInvitation::SECONDARY_TEACHER] = $hearing->secondary_teacher_email;
        }

        return $addresses;
    }

    private function lockStudent(TransitionStudent $student): TransitionStudent
    {
        /** @var TransitionStudent|null $fresh */
        $fresh = TransitionStudent::query()->whereKey($student->id)->lockForUpdate()->first();
        if ($fresh === null) {
            throw ValidationException::withMessages(['hearing' => 'Das Kind gibt es nicht mehr.']);
        }
        $fresh->load('placementDecisions');

        return $fresh;
    }

    private function log(string $action, string $hearingId, TransitionStudent $student): void
    {
        SecurityLog::record($action, Organization::id(), [
            'hearing_id' => $hearingId,
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
        ]);
    }
}
