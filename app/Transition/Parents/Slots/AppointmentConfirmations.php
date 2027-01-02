<?php

namespace App\Transition\Parents\Slots;

use App\Jobs\SendParentMail;
use App\Models\ConversationAppointment;
use App\Models\ParentAccess;
use App\Models\TransitionClass;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\HashKey;
use App\Support\Organization;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Invitations\ParentInvitations;
use App\Transition\Parents\ParentPortal;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Terminbestätigung mit Kalenderdatei an die Eltern (#292, Paket L6, Auflagen 1130, 1131): «Bestätigung an alle» sendet
 * je Person mit bestätigter Adresse eine eigene Mail (`parent_appointment`) mit dem Termin und einer ICS-Datei. Nur für
 * Kinder mit Termin; erneut nur, wenn sich der Termin seit der letzten Bestätigung geändert hat. Personen ohne
 * bestätigte Adresse erhalten den Termin per Brief (zählt die Seite). Nur mit eingeschaltetem Elternzugang.
 */
final class AppointmentConfirmations
{
    /**
     * Stand je Kind: «none» (kein Termin), «open» (mindestens eine Person mit bestätigter Adresse hat noch keine
     * Bestätigung, #696), «sent», «changed».
     *
     * @param  Collection<string, ParentAccess>  $accesses  Zugänge nach Person
     */
    public static function state(TransitionStudent $student, Collection $accesses): string
    {
        $appointment = $student->conversationAppointment;
        if ($appointment === null) {
            return 'none';
        }
        $key = self::key($appointment);
        $guardians = $student->guardians->filter(fn (TransitionGuardian $g): bool => AppointmentSight::sees($appointment, $g, $student));
        $known = $guardians->mapWithKeys(fn (TransitionGuardian $g): array => [$g->id => $accesses->get($g->id)])->filter();
        // Wer jetzt eine Bestätigung erhalten kann, zählt; ist das niemand mehr, zählen die früher gesendeten
        $mailable = $guardians->filter(fn (TransitionGuardian $g): bool => $g->parental() && ParentInvitations::mailable($known->get($g->id), $g))
            ->map(fn (TransitionGuardian $g): ?ParentAccess => $known->get($g->id));
        $relevant = ($mailable->isEmpty() ? $known : $mailable)->filter();
        $sent = $relevant->filter(fn (ParentAccess $a): bool => $a->appointment_mail_at !== null);
        if ($sent->contains(fn (ParentAccess $a): bool => $a->appointment_mail_key !== $key)) {
            return 'changed';
        }

        // Nach dem Gespräch geht keine Bestätigung mehr hinaus: Dann bleibt es beim gesendeten Stand
        $missing = $appointment->scheduled_at->isFuture() && $mailable->isNotEmpty() && $sent->count() < $mailable->count();

        return $sent->isEmpty() || $missing ? 'open' : 'sent';
    }

    /**
     * Bestätigung an alle Eltern der Klasse mit Termin, die noch keine (bzw. eine veraltete) Bestätigung haben.
     *
     * @return array{mails: int, skipped: int}
     *
     * @throws ValidationException
     */
    public function confirmAll(TransitionClass $class): array
    {
        if (! ParentAccessService::enabled()) {
            abort(404);
        }
        $students = $class->students()->entering()->with(['guardians', 'parentAccesses', 'conversationAppointment', 'round'])->get()
            // nur künftige Termine (keine Bestätigung für vergangene Gespräche)
            ->filter(fn (TransitionStudent $s): bool => $s->conversationAppointment !== null
                && $s->conversationAppointment->scheduled_at->isFuture() && ParentAccessService::studentOpen($s));
        if ($students->isEmpty()) {
            throw ValidationException::withMessages(['confirm' => 'Es ist noch kein künftiger Termin geplant.']);
        }
        $accesses = ParentAccess::query()->whereIn('transition_student_id', $students->pluck('id'))->get()->keyBy('transition_guardian_id');
        $mails = 0;
        $skipped = 0;
        foreach ($students as $student) {
            /** @var ConversationAppointment $appointment */
            $appointment = $student->conversationAppointment;
            $key = self::key($appointment);
            foreach ($student->guardians as $guardian) {
                $access = $accesses->get($guardian->id);
                if ($access === null || ! $guardian->parental() || ! ParentInvitations::mailable($access, $guardian) || ! AppointmentSight::sees($appointment, $guardian, $student) || $access->appointment_mail_key === $key) {
                    continue;
                }
                try {
                    ParentAccessService::throttleMail($access);
                } catch (ValidationException) {
                    $skipped++;

                    continue;
                }
                $sent = DB::transaction(function () use ($access, $student, $guardian, $appointment, $key): bool {
                    // erneut unter Sperre lesen: zwei gleichzeitige Klicks senden nur eine Mail
                    /** @var ParentAccess|null $fresh */
                    $fresh = ParentAccess::query()->whereKey($access->id)->lockForUpdate()->first();
                    if ($fresh === null || $fresh->appointment_mail_key === $key) {
                        return false;
                    }
                    self::mark($fresh, $appointment);
                    $dispatch = ParentAccessService::dispatchRecord($student, (string) $guardian->email, SendParentMail::APPOINTMENT);
                    SendParentMail::dispatch($dispatch->id, $dispatch->organization_id, $fresh->id, SendParentMail::APPOINTMENT, '')->afterCommit();

                    return true;
                });
                $mails += $sent ? 1 : 0;
            }
        }
        SecurityLog::record('parent_access.appointments_confirmed', Organization::id(), ['transition_class_id' => $class->id, 'mails' => $mails]);

        return ['mails' => $mails, 'skipped' => $skipped];
    }

    /** Hält fest, welcher Termin dieser Person bestätigt wurde; null = keiner mehr (Absage). */
    public static function mark(ParentAccess $access, ?ConversationAppointment $appointment): void
    {
        $access->forceFill([
            'appointment_mail_at' => $appointment !== null ? now() : null,
            'appointment_mail_for' => $appointment?->scheduled_at,
            'appointment_mail_key' => $appointment !== null ? self::key($appointment) : null,
        ])->save();
    }

    /** Kalenderdatei zum Termin des Kindes, wenn ihn diese Person sehen darf; $withPlace false, wo auch die Mail den Ort nicht nennt (#723). */
    public static function ics(ParentAccess $access, bool $withPlace = true, bool $neutral = false): ?string
    {
        $appointment = AppointmentSight::of($access->student, $access->guardian);

        return $appointment === null ? null : AppointmentIcs::build($appointment->scheduled_at, self::minutes($access->student),
            $withPlace ? ParentPortal::place($access->student, $appointment->place) : null, self::uid($access), self::sequence($access), $neutral);
    }

    /** Dauer des Termins: aus dem gebuchten Fenster, sonst die Vorgabe. */
    public static function minutes(TransitionStudent $student): int
    {
        return $student->conversationAppointment?->minutes() ?? ConversationAppointment::DEFAULT_MINUTES;
    }

    /** HMAC über Zeit und Ort: erkennt geänderte Zeit und geänderten Ort, ohne den Ort zu speichern. */
    public static function key(ConversationAppointment $appointment): string
    {
        return hash_hmac('sha256', $appointment->scheduled_at->copy()->setTimezone('UTC')->toIso8601String()
            .'|'.trim((string) $appointment->place)
            // nur eine eingetragene Dauer (#676): Bestätigungen von früher bleiben gültig
            .($appointment->duration_minutes !== null ? '|'.$appointment->duration_minutes : ''), HashKey::get());
    }

    /** Gleichbleibende UID je Zugang, ohne IDs (HMAC), damit eine neue Bestätigung den Kalendereintrag ersetzt. */
    public static function uid(ParentAccess $access): string
    {
        return substr(hash_hmac('sha256', 'ics|'.$access->id, HashKey::get()), 0, 32);
    }

    /** SEQUENCE der Kalenderdatei: Sekunden seit 2026, steigt mit jeder Bestätigung und jeder Änderung des Termins (#839). */
    public static function sequence(ParentAccess $access): int
    {
        return max(0, max(
            (int) ($access->appointment_mail_at?->getTimestamp() ?? 0),
            (int) ($access->student->conversationAppointment?->updated_at?->getTimestamp() ?? 0),
        ) - 1767225600);
    }
}
