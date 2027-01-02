<?php

namespace App\Transition\Parents\Invitations;

use App\Jobs\SendParentMail;
use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\ParentPortal;
use App\Transition\Parents\Slots\AppointmentSight;
use EduKSX\Core\Data\Actor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Einladung der Eltern zum Gespräch ZE1 (#226, Paket E3, Auflagen 740, 747, 605): je Kind oder für die ganze Klasse.
 *
 * - Mail nur an bestätigte Adressen (E1a), je Person eine eigene Mail mit neuem Link (der bisherige gilt nicht mehr,
 *   der Code vom Brief bleibt). Ausgenommen: Vermerk «kein Elternzugang», gesperrt, widerrufen (bis
 *   der Widerruf aufgehoben ist, #694).
 * - Termin aus «Gespräche planen» (Z3) bzw. «Bitte wählen Sie online einen Termin»; in der Mail nur Datum und Zeit.
 * - Stand je Kind: nicht eingeladen / eingeladen am … / Termin seither geändert (`invited_at`, `invited_for` am Zugang).
 * - Personen ohne bestätigte Adresse brauchen einen Brief (ohne Code, kein Online-Zugang, F2).
 */
final class ParentInvitations
{
    /** Variante der Mail: der Termin hat sich seit der letzten Einladung geändert */
    public const CHANGED = 'changed';

    public function __construct(
        private readonly ParentAccessService $accesses,
    ) {}

    /** Einladung mit Link; nicht, solange die Anmeldung ohne Brief (#745) nicht möglich ist: Der Link führte nicht hinein */
    public static function invitable(?ParentAccess $access, TransitionGuardian $guardian): bool
    {
        return $access !== null && self::mailable($access, $guardian) && ! LoginWithoutLetter::blocked($access, $guardian);
    }

    /** Erhält diese Person Mails zum Termin (ohne Link)? */
    public static function mailable(?ParentAccess $access, TransitionGuardian $guardian): bool
    {
        return $access !== null
            // Vermerk «keine Zustellung» (#327, Auflage 1236)
            && ! $guardian->blocked()
            && $access->no_access_at === null
            && $access->locked_at === null
            && $access->revoked_at === null
            && ParentAccessService::confirmed($access, $guardian);
    }

    /** Braucht diese Person einen Brief ohne Code (keine bestätigte Adresse, kein Vermerk, nicht widerrufen)? */
    public static function needsLetter(?ParentAccess $access, TransitionGuardian $guardian): bool
    {
        // «keine Zustellung» (#327): auch kein Brief über die Klassenlehrperson
        return ! $guardian->blocked() && $access?->no_access_at === null && $access?->revoked_at === null && ! ($access !== null && ParentAccessService::confirmed($access, $guardian));
    }

    /**
     * Brief dieser Person im Sammeldruck der Klasse: `code` mit neuem Code (Adresse bestätigt), `plain` ohne Code, null =
     * kein Brief (Vermerk «kein Elternzugang» bzw. «keine Zustellung», Zugang widerrufen, oder der Brief mit Code ist
     * schon gedruckt und $replace fehlt). Vorschau und PDF fragen beide hier.
     */
    public static function classLetter(?ParentAccess $access, TransitionGuardian $guardian, bool $replace = false): ?string
    {
        if (self::needsLetter($access, $guardian)) {
            return 'plain';
        }
        if ($access === null || $access->no_access_at !== null || $access->revoked_at !== null || $guardian->blocked()) {
            return null;
        }

        // ohne Brief (#745): Der Einmalcode kommt auf Anforderung
        if (LoginWithoutLetter::applies($access)) {
            return null;
        }

        return ! $access->hasCode() || $replace ? 'code' : null;
    }

    /**
     * Stand der Einladung eines Kindes. `letters` sind die Briefe ohne Code, `code_letters` die noch nicht gedruckten mit Code.
     *
     * @param  Collection<string, ParentAccess>  $accesses  Zugänge nach Person
     * @return array{state: string, invited_on: string|null, mails: int, letters: int, code_letters: int}
     */
    public static function state(TransitionStudent $student, Collection $accesses): array
    {
        $invited = $student->guardians->map(fn (TransitionGuardian $g): ?ParentAccess => $accesses->get($g->id))
            ->filter(fn (?ParentAccess $a): bool => $a?->invited_at !== null);
        // ein geänderter Termin betrifft nur Erziehungsberechtigte (#877)
        $changed = $student->guardians->contains(fn (TransitionGuardian $g): bool => $g->parental() && ($a = $accesses->get($g->id)) !== null && self::changed($student, $g, $a));
        /** @var Carbon|null $last */
        $last = $invited->max(fn (ParentAccess $a): ?Carbon => $a->invited_at);

        return [
            'state' => $invited->isEmpty() ? 'not_invited' : ($changed ? 'changed' : 'invited'),
            'invited_on' => $last?->copy()->setTimezone('Europe/Zurich')->toDateString(),
            'mails' => $student->guardians->filter(fn (TransitionGuardian $g): bool => self::invitable($accesses->get($g->id), $g))->count(),
            'letters' => $student->guardians->filter(fn (TransitionGuardian $g): bool => self::needsLetter($accesses->get($g->id), $g))->count(),
            'code_letters' => $student->guardians->filter(fn (TransitionGuardian $g): bool => self::classLetter($accesses->get($g->id), $g) === 'code')->count(),
        ];
    }

    /**
     * Kind einladen: je bestätigte Person eine Mail. Anzahl Mails.
     *
     * @throws ValidationException keine Person mit bestätigter Adresse bzw. Mailgrenze erreicht
     */
    public function invite(TransitionStudent $student, ?Actor $actor = null): int
    {
        $student->loadMissing(['guardians', 'conversationAppointment']);
        $accesses = self::accessesOf([$student]);
        $sent = 0;
        foreach ($student->guardians as $guardian) {
            $access = $accesses->get($guardian->id);
            if ($access === null || ! self::invitable($access, $guardian)) {
                continue;
            }
            $this->send($student, $guardian, $access, $actor);
            $sent++;
        }
        if ($sent === 0) {
            $blocked = $student->guardians->contains(fn (TransitionGuardian $g): bool => ($a = $accesses->get($g->id)) !== null && self::mailable($a, $g));
            throw ValidationException::withMessages(['parent_access' => $blocked ? LoginWithoutLetter::BLOCKED : 'Für dieses Kind ist keine E-Mail-Adresse bestätigt. Bitte einen Brief drucken.']);
        }

        return $sent;
    }

    /**
     * Mehrere Kinder einladen (Klasse); Personen an der Mailgrenze werden übersprungen.
     *
     * @param  iterable<TransitionStudent>  $students
     * @return array{mails: int, skipped: int}
     */
    public function inviteMany(iterable $students, ?Actor $actor = null): array
    {
        $mails = 0;
        $skipped = 0;
        $students = collect($students);
        // Zugänge aller Kinder vorab (keine Abfrage je Person)
        $accesses = self::accessesOf($students->all());
        foreach ($students as $student) {
            $student->loadMissing(['guardians', 'conversationAppointment']);
            foreach ($student->guardians as $guardian) {
                $access = $accesses->get($guardian->id);
                if ($access === null || ! self::invitable($access, $guardian)) {
                    continue;
                }
                try {
                    $this->send($student, $guardian, $access, $actor);
                    $mails++;
                } catch (ValidationException) {
                    $skipped++;
                }
            }
        }

        return ['mails' => $mails, 'skipped' => $skipped];
    }

    /** Hat sich der Termin seit der Einladung für diese Person geändert? Einer, von dem sie nichts erfahren soll, zählt nicht (#1074). */
    public static function changed(TransitionStudent $student, TransitionGuardian $guardian, ParentAccess $access): bool
    {
        return $access->invited_at !== null && ! AppointmentSight::hidden($student, $guardian)
            && ! self::sameMoment($access->invited_for, AppointmentSight::of($student, $guardian)?->scheduled_at);
    }

    /** Termin des Zuteilungsgesprächs als Text, wie ihn diese Person sehen darf; mit Ort nur für den Brief (die Mail nennt keinen Ort). */
    public static function appointmentText(TransitionStudent $student, TransitionGuardian $guardian, bool $withPlace): ?string
    {
        $appointment = AppointmentSight::of($student, $guardian);
        if ($appointment === null) {
            return null;
        }
        $at = $appointment->scheduled_at->copy()->setTimezone('Europe/Zurich');
        $at->locale('de');
        $text = $at->isoFormat('dddd, DD.MM.YYYY').', '.$at->format('H:i').' Uhr';
        $place = trim((string) ParentPortal::place($student, $appointment->place));

        return $withPlace && $place !== '' ? $text.', '.$place : $text;
    }

    /** @throws ValidationException */
    private function send(TransitionStudent $student, TransitionGuardian $guardian, ParentAccess $access, ?Actor $actor): void
    {
        $guardian->setRelation('student', $student);
        $current = AppointmentSight::of($student, $guardian)?->scheduled_at;
        $changed = self::changed($student, $guardian, $access);
        $this->accesses->mailLink($guardian, SendParentMail::INVITATION, [
            'invited_at' => now(),
            'invited_for' => $current,
        ], $changed ? self::CHANGED : '', 'parent_access.invited', $actor, $access);
    }

    /**
     * Zugänge der Personen dieser Kinder, nach Person.
     *
     * @param  array<int, TransitionStudent>  $students
     * @return Collection<string, ParentAccess>
     */
    private static function accessesOf(array $students): Collection
    {
        $ids = array_map(fn (TransitionStudent $s): string => $s->id, $students);

        /** @var Collection<string, ParentAccess> */
        return ParentAccess::query()->whereIn('transition_student_id', $ids)->get()->keyBy('transition_guardian_id')->toBase();
    }

    private static function sameMoment(?Carbon $a, ?Carbon $b): bool
    {
        return $a === null || $b === null ? $a === $b : $a->equalTo($b);
    }
}
