<?php

namespace App\Transition\Parents\Slots;

use App\Models\ConversationAppointment;
use App\Models\ConversationWaiver;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Transition\Parents\ContactProtection;
use Illuminate\Support\Facades\DB;

/**
 * Wer sieht den Gesprächstermin (#1074, EduKSX-Architektur RO21 d, Auflagen 2735–2738)? Ohne Schutz der Kontaktangaben beide
 * Erziehungsberechtigten. Mit Schutz nur die Person, die online gebucht hat, sonst jene, mit der ihn die Klassenlehrperson vereinbart hat;
 * ohne diese Angabe niemand. Das gilt für jede Ausgabe an Eltern und bleibt, wenn der Schutz endet oder der Termin verschoben wird.
 * Jede neue Ausgabe an Eltern fragt hier.
 */
final class AppointmentSight
{
    /** Termin des Kindes, wie ihn diese Person sehen darf; null auch, wenn sie von ihm nichts erfahren soll. */
    public static function of(TransitionStudent $student, TransitionGuardian $guardian): ?ConversationAppointment
    {
        $appointment = $student->conversationAppointment;

        return $appointment !== null && self::sees($appointment, $guardian, $student) ? $appointment : null;
    }

    public static function sees(ConversationAppointment $appointment, TransitionGuardian $guardian, TransitionStudent $student): bool
    {
        return ! self::limited($appointment, $student) || $appointment->knownTo() === $guardian->id;
    }

    /** Gibt es einen Termin, von dem diese Person nichts erfahren soll? */
    public static function hidden(TransitionStudent $student, TransitionGuardian $guardian): bool
    {
        return $student->conversationAppointment !== null && self::of($student, $guardian) === null;
    }

    /** Ist der Termin nur für eine Person bestimmt? */
    public static function limited(ConversationAppointment $appointment, TransitionStudent $student): bool
    {
        return $appointment->restricted || ContactProtection::applies($student);
    }

    /** Geplantes Datum des Standortgesprächs (#1080): dieselbe Regel, mit der Person, mit der es die Klassenlehrperson vereinbart hat. */
    public static function seesTalk(TransitionForm $form, TransitionGuardian $guardian, TransitionStudent $student): bool
    {
        return (! $form->preliminary_talk_restricted && ! ContactProtection::applies($student)) || $form->preliminary_talk_guardian_id === $guardian->id;
    }

    /** Gelten Termin und Verzicht dieses Kindes je Person, jetzt oder aus der Zeit des Schutzes? */
    public static function perPerson(TransitionStudent $student): bool
    {
        return ContactProtection::applies($student)
            || ConversationAppointment::query()->where('transition_student_id', $student->id)->where('restricted', true)->exists()
            || ConversationWaiver::query()->where('transition_student_id', $student->id)->where('restricted', true)->exists();
    }

    /**
     * Zuerst in jeder Transaktion, die Termin oder Schutz ändert: Sonst bliebe ein Termin, der gleichzeitig mit dem Schutz entsteht, nach
     * dessen Ende für beide sichtbar. Ohne Sperre für Fremdschlüssel.
     */
    public static function lockStudent(string $studentId): void
    {
        $query = TransitionStudent::query()->whereKey($studentId)->toBase();
        (DB::getDriverName() === 'pgsql' ? $query->lock('for no key update') : $query->lockForUpdate())->value('id');
    }

    /**
     * Vor dem Schreiben eines der drei Vermerke, in derselben Transaktion: zuerst das Kind, dann das Formular, wie beim Speichern der
     * Klassenlehrperson. So sieht ein gleichzeitig entstehender Termin den Schutz, und die beiden blockieren einander nicht.
     */
    public static function lockForProtection(string $studentId): void
    {
        self::lockStudent($studentId);
        TransitionForm::query()->where('transition_student_id', $studentId)->lockForUpdate()->value('id');
    }

    /** Der Schutz gilt jetzt: Bestehender Termin und Verzicht bleiben auch danach nur für die eine Person. Ohne neuen Stand für die Klassenlehrperson. */
    public static function restrict(string $studentId): void
    {
        TransitionForm::query()->where('transition_student_id', $studentId)->toBase()->update(['preliminary_talk_restricted' => true]);
        ConversationAppointment::query()->where('transition_student_id', $studentId)->toBase()->update(['restricted' => true]);
        ConversationWaiver::query()->where('transition_student_id', $studentId)->toBase()->update(['restricted' => true]);
    }

    /** Name oder Berechtigung geändert: Die neue Person hat weder gebucht noch verzichtet. Neuer Stand: Eine offene Terminplanung trägt sie nicht wieder ein. */
    public static function forgetPerson(string $guardianId): void
    {
        foreach (['booked_by_guardian_id', 'agreed_with_guardian_id'] as $column) {
            ConversationAppointment::query()->where($column, $guardianId)->toBase()->update([$column => null, 'lock_version' => DB::raw('lock_version + 1')]);
        }
        // ohne neuen Stand: Die Klassenlehrperson ändert Namen und Datum im selben Formular; es sendet die Person nur, wenn sie geändert ist
        TransitionForm::query()->where('preliminary_talk_guardian_id', $guardianId)->toBase()->update(['preliminary_talk_guardian_id' => null]);
        ConversationWaiver::query()->where('transition_guardian_id', $guardianId)->toBase()->update(['transition_guardian_id' => null]);
    }
}
