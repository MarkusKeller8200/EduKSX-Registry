<?php

namespace App\Transition\Process;

use App\Models\ConversationAppointment;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Deadline;
use App\Transition\RoundLock;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gespräche planen (#198, Paket Z3 aus #189; Entscheid D1: die KLP führt ZE1/ZE2): Termin des Zuteilungsgesprächs
 * (ZE1) je Kind der eigenen Klasse, nur Datum, Zeit und Ort. Die Prüfung «eigene Klasse» macht der Aufrufer (BOLA wie
 * Uebertritt\StudentController::authorizeStudent). Kein Versand an Eltern (Auflage 605, erst mit Z6). Die
 * ZE2-Planung der Sekundarschule (SecondTalkPlanning) bleibt getrennt (Auflage 604).
 *
 * - Gleichzeitige Bearbeitung über lock_version (0 = noch kein Termin).
 * - Nach Ablauf der Frist der Klasse und in einer abgeschlossenen Einschulung nur lesen.
 * - Protokoll nur mit IDs (kein Termin, kein Ort).
 */
final class ConversationAppointments
{
    public const STALE = 'Der Termin wurde inzwischen geändert. Bitte die Seite neu laden und erneut speichern.';

    /**
     * Termin speichern (anlegen oder ändern).
     *
     * @throws ValidationException Frist abgelaufen, Einschulung abgeschlossen oder veralteter Stand
     */
    public function save(TransitionStudent $student, Carbon $scheduledAt, ?string $place, int $version): ConversationAppointment
    {
        self::assertWritable($student);
        try {
            $appointment = DB::transaction(function () use ($student, $scheduledAt, $place, $version): ConversationAppointment {
                $appointment = ConversationAppointment::query()->where('transition_student_id', $student->id)->lockForUpdate()->first();
                if ($appointment === null) {
                    if ($version !== 0) {
                        throw ValidationException::withMessages(['lock_version' => self::STALE]);
                    }
                    $appointment = new ConversationAppointment;
                    // Stand 1 beim Anlegen: 0 heisst «noch kein Termin», ein zweites Fenster mit 0 verliert
                    $appointment->forceFill(['transition_student_id' => $student->id, 'lock_version' => 1]);
                } else {
                    $appointment->assertLockVersion($version);
                }
                $appointment->forceFill(['scheduled_at' => $scheduledAt, 'place' => $place])->save();

                return $appointment;
            });
        } catch (StaleModel|UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['lock_version' => self::STALE]);
        }
        SecurityLog::record('conversation_appointment.saved', Organization::id(), [
            'appointment_id' => $appointment->id,
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
        ]);

        return $appointment;
    }

    /**
     * Termin löschen; ohne Termin geschieht nichts.
     *
     * @throws ValidationException Frist abgelaufen, Einschulung abgeschlossen oder veralteter Stand
     */
    public function delete(TransitionStudent $student, int $version): void
    {
        self::assertWritable($student);
        try {
            $deleted = DB::transaction(function () use ($student, $version): ?string {
                $appointment = ConversationAppointment::query()->where('transition_student_id', $student->id)->lockForUpdate()->first();
                if ($appointment === null) {
                    return null;
                }
                $appointment->assertLockVersion($version);
                $appointment->delete();

                return $appointment->id;
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => self::STALE]);
        }
        if ($deleted !== null) {
            SecurityLog::record('conversation_appointment.deleted', Organization::id(), [
                'appointment_id' => $deleted,
                'student_id' => $student->id,
                'round_id' => $student->transition_round_id,
            ]);
        }
    }

    /** Termin des Kindes noch änderbar (Frist der Klasse bzw. des Kindes, Einschulung offen). */
    public static function writable(TransitionStudent $student): bool
    {
        return ! $student->round->isClosed() && ! Deadline::passed(Deadline::forStudent($student));
    }

    /**
     * Anzahl geplanter Gespräche einer Einschulung (Übersicht Zuteilung der Verwaltung Sek): nur die Zahl, ohne
     * Kinder «nicht eintretend» (deren Termine sind ohnehin gelöscht).
     */
    public static function plannedCount(TransitionRound $round): int
    {
        return ConversationAppointment::query()
            ->whereHas('student', fn (Builder $q) => $q->where('transition_round_id', $round->id)->whereNull('not_entering_at'))
            ->count();
    }

    private static function assertWritable(TransitionStudent $student): void
    {
        RoundLock::assertWritable($student->round, 'appointment');
        $deadline = Deadline::forStudent($student);
        if (Deadline::passed($deadline)) {
            throw ValidationException::withMessages(['appointment' => Deadline::lockedMessage($deadline)]);
        }
    }
}
