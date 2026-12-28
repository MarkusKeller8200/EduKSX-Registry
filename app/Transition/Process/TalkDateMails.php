<?php

namespace App\Transition\Process;

use App\Jobs\SendParentMail;
use App\Jobs\SendTalkDateNotice;
use App\Models\ParentAccess;
use App\Models\SecondTalkTeacher;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\HashKey;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Transition\Access\TeacherAccess;
use App\Transition\Deadline;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Invitations\ParentInvitations;
use App\Transition\RoundLock;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Geplantes Datum des Standortgesprächs per E-Mail mitteilen (#744, U103, Auflagen 2070–2077):
 *
 * - nur mit dem Systemschalter (Vorgabe aus) und nur auf Knopfdruck der Klassenlehrperson, nie beim Speichern
 * - Eltern nur mit bestätigter Adresse; an der Sek eine Lehrperson, die die Schulleitung dafür freigegeben hat. Die
 *   Klassenlehrperson sieht davon nur Name und Schulhaus
 * - gespeichert wird je Person der Eltern und einmal für die Sek, wann und für welches Datum die Mail ausgelöst wurde; welche
 *   Lehrperson gewählt war, nirgends
 * - die Mail ändert die Freigabe im Elternzugang nicht
 */
final class TalkDateMails
{
    /** Höchstens so viele Mails an die Sek je Kind und Tag */
    private const PER_DAY = 5;

    /** Sperre für dieselbe Lehrperson zum selben Datum, in Sekunden */
    private const REPEAT = 600;

    public static function enabled(): bool
    {
        return RegistrySettings::talkDateMails();
    }

    /** Datum, das jetzt mitgeteilt werden darf; null = keines. */
    public static function date(TransitionStudent $student): ?string
    {
        $form = $student->form;
        $date = $form?->preliminary_talk_planned_on?->toDateString();
        if (! self::enabled() || $date === null || $date < now()->toDateString() || $form->submitted_at !== null || $student->round->isHeld()
            || ! ParentAccessService::studentOpen($student) || Deadline::passed(Deadline::forStudent($student))) {
            return null;
        }

        return $date;
    }

    /**
     * Angaben für den Schritt «Gespräch»; null, solange der Schalter aus ist.
     *
     * @return array{date: string|null, parents: list<array{name: string, reason: string|null, sent_on: string|null, sent_for: string|null}>, teachers: list<array{id: string, name: string, house: string|null}>, teacher_sent_on: string|null, teacher_sent_for: string|null}|null
     */
    public static function props(TransitionStudent $student): ?array
    {
        if (! self::enabled()) {
            return null;
        }
        $accesses = self::accesses($student);

        return [
            'date' => self::date($student),
            'parents' => ! ParentAccessService::enabled() ? [] : array_values($student->guardians->sortBy('position')->map(function (TransitionGuardian $g) use ($accesses): array {
                $access = $accesses->get($g->id);

                return [
                    'name' => trim($g->first_name.' '.$g->last_name),
                    'reason' => ParentInvitations::mailable($access, $g) ? null : ParentAccessService::status($access, $g)['label'],
                    'sent_on' => self::day($access?->talk_mail_at),
                    'sent_for' => $access?->talk_mail_for?->toDateString(),
                ];
            })->all()),
            'teachers' => array_values(self::teachers($student)->map(fn (SecondTalkTeacher $t): array => ['id' => $t->id, 'name' => $t->name, 'house' => $t->house?->name])->all()),
            'teacher_sent_on' => self::day($student->form?->talk_notice_at),
            'teacher_sent_for' => $student->form?->talk_notice_for?->toDateString(),
        ];
    }

    /**
     * @param  string  $date  Datum, das die Seite angezeigt hat
     * @return array{parents: int, teacher: bool}
     *
     * @throws ValidationException
     */
    public function send(TransitionStudent $student, TeacherAccess $by, string $date, bool $parents, ?string $teacherId): array
    {
        RoundLock::assertAccessible($student->transition_round_id, 'talk_mail');
        if (self::date($student) !== $date) {
            throw ValidationException::withMessages(['talk_mail' => 'Das geplante Datum hat sich geändert oder lässt sich nicht mehr mitteilen. Bitte die Seite neu laden.']);
        }
        if (! $parents && $teacherId === null) {
            throw ValidationException::withMessages(['talk_mail' => 'Bitte wählen Sie, wer die E-Mail erhält.']);
        }
        $teacher = null;
        if ($teacherId !== null) {
            $teacher = self::teachers($student)->firstWhere('id', $teacherId)
                ?? throw ValidationException::withMessages(['teacher' => 'Bitte wählen Sie eine Lehrperson aus der Liste.']);
        }
        $count = $parents ? $this->sendParents($student, $date) : 0;
        if ($count === 0 && $teacher === null) {
            throw ValidationException::withMessages(['talk_mail' => 'Es wurde keine E-Mail ausgelöst. Die Eltern haben keine bestätigte Adresse, oder es ging eben erst eine Mail an sie.']);
        }
        if ($teacher !== null) {
            $this->sendTeacher($student, $teacher, $by, $date);
        }
        // nie Kind und gewählte Lehrperson zusammen (Auflage 2073)
        SecurityLog::record('talk_dates.mailed', Organization::id(), ['student_id' => $student->id, 'parents' => $count, 'secondary' => $teacher !== null ? 1 : 0], actor: $by->actor());

        return ['parents' => $count, 'teacher' => $teacher !== null];
    }

    private function sendParents(TransitionStudent $student, string $date): int
    {
        if (! ParentAccessService::enabled()) {
            return 0;
        }
        $count = 0;
        $accesses = self::accesses($student);
        foreach ($student->guardians as $guardian) {
            $access = $accesses->get($guardian->id);
            if ($access === null || ! ParentInvitations::mailable($access, $guardian)) {
                continue;
            }
            try {
                ParentAccessService::throttleMail($access);
            } catch (ValidationException) {
                continue;
            }
            DB::transaction(function () use ($access, $student, $guardian, $date): void {
                $access->forceFill(['talk_mail_at' => now(), 'talk_mail_for' => $date])->save();
                $dispatch = ParentAccessService::dispatchRecord($student, (string) $guardian->email, SendParentMail::TALK_DATE);
                SendParentMail::dispatch($dispatch->id, $dispatch->organization_id, $access->id, SendParentMail::TALK_DATE, '', $date)->afterCommit();
            });
            $count++;
        }

        return $count;
    }

    private function sendTeacher(TransitionStudent $student, SecondTalkTeacher $teacher, TeacherAccess $by, string $date): void
    {
        // Kind und Lehrperson nur als HMAC mit kurzem Ablauf (Auflage 2073)
        $repeat = 'talk-date:'.self::hash($student->id.'|'.$teacher->id.'|'.$date);
        $day = 'talk-date-day:'.self::hash($student->id);
        if (RateLimiter::tooManyAttempts($repeat, 1)) {
            throw ValidationException::withMessages(['teacher' => 'Diese Lehrperson hat das Datum eben erhalten. Bitte warten Sie zehn Minuten.']);
        }
        if (RateLimiter::tooManyAttempts($day, self::PER_DAY)) {
            throw ValidationException::withMessages(['teacher' => 'Für dieses Kind gingen heute schon zu viele E-Mails an die Sekundarschule. Bitte melden Sie sich direkt bei der Lehrperson.']);
        }
        RateLimiter::hit($repeat, self::REPEAT);
        RateLimiter::hit($day, 86400);
        DB::transaction(function () use ($student, $teacher, $by, $date): void {
            // ohne Modell-Ereignisse: kein neuer Stand des Formulars, sonst ginge eine offene Eingabe verloren
            self::mark($student->id, now(), $date);
            $dispatch = ParentAccessService::dispatchRecord($student, $teacher->email, SendTalkDateNotice::TYPE);
            SendTalkDateNotice::dispatch($dispatch->id, $dispatch->organization_id, $student->id, $teacher->id, $by->teacherId(), $date)->afterCommit();
        });
    }

    /** @return Collection<int, SecondTalkTeacher> freigegeben, mit erlaubter Adresse, aus der Einschulung des Kindes */
    public static function teachers(TransitionStudent $student): Collection
    {
        return SecondTalkTeachers::of($student->round)
            ->filter(fn (SecondTalkTeacher $t): bool => $t->joins_location_talks && SecondTalkPlanning::allowsSecondaryEmail($t->email))->values()->toBase();
    }

    /** Mail an diese Person ging doch nicht hinaus: Der Stand sagt es nicht länger. */
    public static function parentNotSent(string $accessId, string $date): void
    {
        ParentAccess::query()->whereKey($accessId)->whereDate('talk_mail_for', $date)->get()
            ->each(fn (ParentAccess $a) => $a->forceFill(['talk_mail_at' => null, 'talk_mail_for' => null])->save());
    }

    public static function teacherNotSent(string $studentId, string $date): void
    {
        if (TransitionForm::query()->where('transition_student_id', $studentId)->whereDate('talk_notice_for', $date)->exists()) {
            self::mark($studentId, null, null);
        }
    }

    /** Zweck erfüllt (Auflage 2036): mit dem durchgeführten Gespräch, dem Abschluss und dem Löschen des Datums durch den Lösch-Job. */
    public static function clear(TransitionForm $form): void
    {
        $form->forceFill(['talk_notice_at' => null, 'talk_notice_for' => null]);
        ParentAccess::query()->where('transition_student_id', $form->transition_student_id)->whereNotNull('talk_mail_at')->get()
            ->each(fn (ParentAccess $a) => $a->forceFill(['talk_mail_at' => null, 'talk_mail_for' => null])->save());
    }

    public static function label(string $date): string
    {
        return Carbon::parse($date)->locale('de')->isoFormat('dddd, DD.MM.YYYY');
    }

    private static function mark(string $studentId, ?Carbon $at, ?string $date): void
    {
        TransitionForm::query()->where('transition_student_id', $studentId)->toBase()->update(['talk_notice_at' => $at, 'talk_notice_for' => $date]);
    }

    /** @return Collection<string, ParentAccess> nach Person */
    private static function accesses(TransitionStudent $student): Collection
    {
        return ParentAccess::query()->where('transition_student_id', $student->id)->get()->toBase()->keyBy('transition_guardian_id');
    }

    private static function day(?Carbon $at): ?string
    {
        return $at?->copy()->setTimezone('Europe/Zurich')->toDateString();
    }

    private static function hash(string $value): string
    {
        return hash_hmac('sha256', 'talk-date|'.$value, HashKey::get());
    }
}
