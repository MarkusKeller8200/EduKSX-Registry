<?php

namespace App\Transition\ClassAssignment;

use App\Access\HouseSight;
use App\Jobs\SendParentMail;
use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Retention\RetentionDates;
use App\Support\Features;
use App\Support\RegistrySettings;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Access\ParentAccessToken;
use App\Transition\Parents\ContactProtection;
use App\Transition\Process\ProceedingMark;
use App\Transition\Process\RoundSchedule;
use App\Transition\RoundLock;
use Carbon\CarbonImmutable;
use EduKSX\Core\Data\Actor;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Klassenzuteilung im Elternzugang (#739, U105, Auflagen 2044–2049): Nach der Einteilung öffnet sich der Zugang für 14 Tage und zeigt
 * nur Klasse, Schulhaus und Klassenlehrperson des eigenen Kindes. Systemschalter mit Vorgabe aus. Die Mail löst die Verwaltung aus.
 *
 * @phpstan-type Window array{from: CarbonImmutable, until: CarbonImmutable, delayed_by: string|null}
 * @phpstan-type Person array{guardian: TransitionGuardian, access: ParentAccess|null, state: string, label: string}
 * @phpstan-type Entry array{student: TransitionStudent, excluded: string|null, persons: list<Person>}
 * @phpstan-type AnnouncementClass array{id: string, name: string, place: string, teacher: string, entries: list<Entry>}
 */
final class ClassAnnouncement
{
    /** Kalendertage, der erste zählt mit */
    public const DAYS = 14;

    /** kann sich nicht anmelden */
    public const NONE = 'none';

    public const OPEN = 'open';

    /** nach der Benachrichtigung umgeteilt */
    public const AGAIN = 'again';

    public const INFORMED = 'informed';

    public const ENDED = 'Die Einschulung ist abgeschlossen oder war es schon einmal. Die Zugänge der Eltern sind damit gelöscht.';

    /** Solange diese Termine laufen, brauchen die Eltern den übrigen Elternzugang. */
    private const BEFORE = ['transfer_talks_to_on', 'placement_requests_due_on', 'signatures_due_on', 'second_submission_due_on'];

    public function __construct(private readonly ParentAccessService $accesses) {}

    public static function enabled(): bool
    {
        return Features::classAssignment() && ParentAccessService::enabled() && RegistrySettings::parentClassAnnouncement();
    }

    /** Warum es keine Mitteilung im Elternzugang (mehr) gibt; null = möglich. */
    public static function refusal(TransitionRound $round): ?string
    {
        return match (true) {
            $round->isHeld() => RoundLock::HELD,
            ! $round->isAccessible(), $round->reopened_at !== null => self::ENDED,
            default => null,
        };
    }

    /**
     * Fenster ab dem späteren von Termin und Abschluss der Einteilung, frühestens nach den Terminen, für die Eltern den übrigen Zugang
     * brauchen, und höchstens bis zum Ende aller Zugänge (Auflage 2045). null = noch keines.
     *
     * @return Window|null
     */
    public static function window(TransitionRound $round): ?array
    {
        $start = self::start($round);
        if ($start === null) {
            return null;
        }
        $until = $start['from']->startOfDay()->addDays(self::DAYS)->min($round->accessEndsAt())->subSecond();

        return $until->greaterThan($start['from']) ? $start + ['until' => $until] : null;
    }

    /**
     * Beginn, auch wenn bis zum Ende der Zugänge keine Zeit bleibt; `delayed_by` nennt den Termin, der ihn hinausschiebt.
     *
     * @return array{from: CarbonImmutable, delayed_by: string|null}|null
     */
    public static function start(TransitionRound $round): ?array
    {
        if (self::refusal($round) !== null || $round->class_announcement_on === null || $round->placement_completed_at === null) {
            return null;
        }
        $from = self::day($round->class_announcement_on)->max(CarbonImmutable::instance($round->placement_completed_at)->setTimezone(RetentionDates::TIMEZONE));
        $delayedBy = null;
        foreach (self::BEFORE as $column) {
            $date = $round->getAttribute($column);
            if ($date instanceof Carbon && self::day($date)->addDay()->greaterThan($from)) {
                $from = self::day($date)->addDay();
                $delayedBy = self::label($column);
            }
        }

        return ['from' => $from, 'delayed_by' => $delayedBy];
    }

    /** @return list<string> Termine der Eltern, die im Terminplan fehlen und den Beginn darum nicht hinausschieben */
    public static function missingDates(TransitionRound $round): array
    {
        return array_map(self::label(...), array_values(array_filter(self::BEFORE, fn (string $column): bool => $round->getAttribute($column) === null)));
    }

    private static function label(string $column): string
    {
        return (RoundSchedule::FIELDS + RoundSchedule::DEADLINES)[$column];
    }

    public static function open(TransitionRound $round): bool
    {
        if (! self::enabled()) {
            return false;
        }
        $window = self::window($round);

        return $window !== null && now()->betweenIncluded($window['from'], $window['until']);
    }

    /** Letzter Tag, an dem Eltern die Klasse noch sehen bzw. sehen werden; null = keiner. */
    public static function endsOn(TransitionRound $round): ?string
    {
        $until = self::enabled() ? (self::window($round)['until'] ?? null) : null;

        return $until?->isFuture() ? $until->toDateString() : null;
    }

    /**
     * Was die Eltern im Fenster sehen; null = nur «Die Schule informiert Sie direkt», gleich für jeden Grund (Auflage 2046), auch bei
     * geschützten Kontaktangaben (#884).
     *
     * @return array{class: string, house: string, teacher: string|null}|null
     */
    public static function forParents(TransitionStudent $student): ?array
    {
        $class = $student->classAssignment?->secondaryClass;
        if ($class === null || ClassLetters::excluded($student, ProceedingMark::for($student->round)) !== null || ContactProtection::applies($student)) {
            return null;
        }
        $teacher = trim((string) $class->teacher_name);

        return ['class' => $class->name, 'house' => $class->house->name ?? '', 'teacher' => $teacher !== '' ? $teacher : null];
    }

    /**
     * Klassen mit Kindern und ihren Erziehungsberechtigten: wer sich anmelden kann und wer schon benachrichtigt ist.
     *
     * @return array<string, AnnouncementClass>
     */
    public static function classes(TransitionRound $round, HouseSight $sight): array
    {
        $students = ClassAssignmentOverview::students($round, $sight, ['guardians', 'round', 'classAssignment.secondaryClass.house']);
        $accesses = ParentAccess::query()->whereIn('transition_student_id', $students->modelKeys())->get()->keyBy('transition_guardian_id');
        $proceedings = ProceedingMark::for($round);
        $from = self::window($round)['from'] ?? null;

        return ClassLetters::group($students, function (TransitionStudent $student) use ($accesses, $proceedings, $from): array {
            $excluded = ClassLetters::excluded($student, $proceedings);
            // wie ContactProtection, aus den geladenen Angaben
            $protected = $student->contact_protected_at !== null
                || $student->guardians->contains(fn (TransitionGuardian $g): bool => $g->no_delivery_at !== null || $accesses->get($g->id)?->no_access_at !== null);

            return [
                'student' => $student,
                'excluded' => $excluded,
                'persons' => $excluded !== null ? [] : array_values($student->guardians->sortBy('position')
                    ->map(fn (TransitionGuardian $g): array => self::person($student, $g, $accesses->get($g->id), $from, $protected))->all()),
            ];
        });
    }

    /** @return Person */
    private static function person(TransitionStudent $student, TransitionGuardian $guardian, ?ParentAccess $access, ?CarbonImmutable $from, bool $protected): array
    {
        // geladenes Kind mitgeben: sonst eine Abfrage je Person beim Versand
        $guardian->setRelation('student', $student);
        $status = ParentAccessService::status($access, $guardian);
        $announced = $access?->class_announced_at;
        $moved = $student->classAssignment?->changed_after_completion_at;
        [$state, $label] = match (true) {
            $status['no_delivery'] => [self::NONE, 'keine Zustellung'],
            in_array($status['state'], ['no_access', 'locked', 'revoked'], true) || ! $status['confirmed'] => [self::NONE, $status['label']],
            // ohne Brief zeigt der Elternzugang die Klasse nicht (#745)
            $status['without_letter'], $protected => [self::NONE, 'per Brief'],
            // auch mit Link kein Zugang: Die Anmeldung verlangt den Code vom Brief
            ! $status['has_code'] => [self::NONE, 'Brief mit Code fehlt'],
            // ohne gültigen Link (Widerruf, neue Adresse) nützt die frühere Mail nichts mehr
            $announced === null || $from === null || $announced->lessThan($from) || ! $status['link_active'] => [self::OPEN, 'noch nicht benachrichtigt'],
            $moved !== null && $moved->greaterThan($announced) => [self::AGAIN, 'umgeteilt, neu benachrichtigen'],
            default => [self::INFORMED, 'benachrichtigt am '.$announced->copy()->setTimezone(RetentionDates::TIMEZONE)->format('d.m.Y')],
        };

        return ['guardian' => $guardian, 'access' => $access, 'state' => $state, 'label' => $label];
    }

    /**
     * @param  list<AnnouncementClass>  $classes
     * @return list<Person> Personen, die eine Mail erhalten
     */
    public static function recipients(array $classes): array
    {
        $recipients = [];
        foreach ($classes as $class) {
            foreach ($class['entries'] as $entry) {
                foreach ($entry['persons'] as $person) {
                    if (in_array($person['state'], [self::OPEN, self::AGAIN], true)) {
                        $recipients[] = $person;
                    }
                }
            }
        }

        return $recipients;
    }

    /**
     * Prüfwert der Anzeige: Gesendet wird nur an die Personen und zu den Klassen, die die Seite vorher gezeigt hat.
     *
     * @param  list<AnnouncementClass>  $classes
     */
    public static function version(array $classes): string
    {
        return hash('sha256', (string) json_encode(array_map(fn (array $class): array => [
            $class['id'], $class['name'], $class['place'], $class['teacher'],
            array_map(fn (array $e): array => [$e['student']->id, $e['excluded'], array_map(fn (array $p): array => [$p['guardian']->id, $p['state']], $e['persons'])], $class['entries']),
        ], $classes), JSON_THROW_ON_ERROR));
    }

    /**
     * Mail mit neuem Link, gültig bis zum Ende des Fensters. Wer die Mailgrenze erreicht hat, wird übersprungen und bleibt offen.
     *
     * @param  list<AnnouncementClass>  $classes
     * @return array{mails: int, skipped: int}
     *
     * @throws ValidationException ausserhalb des Fensters
     */
    public function send(TransitionRound $round, array $classes, ?Actor $actor = null): array
    {
        $window = self::open($round) ? self::window($round) : null;
        if ($window === null) {
            throw ValidationException::withMessages(['klasse' => 'Benachrichtigen lässt sich nur, solange die Klassenzuteilung im Elternzugang sichtbar ist.']);
        }
        $result = ['mails' => 0, 'skipped' => 0];
        $until = Carbon::instance($window['until']);
        foreach (self::recipients($classes) as ['guardian' => $guardian, 'access' => $access]) {
            try {
                $this->accesses->mailLink($guardian, SendParentMail::CLASS_ANNOUNCEMENT, ['class_announced_at' => now()], '', 'parent_access.class_announced', $actor, $access, $until);
                $result['mails']++;
            } catch (ValidationException) {
                $result['skipped']++;
            }
        }

        return $result;
    }

    /** Die Mail ging nicht hinaus: Die Person gilt nicht als benachrichtigt, sofern inzwischen kein neuerer Link besteht (Auflage 2049). */
    public static function notSent(string $accessId, #[\SensitiveParameter] string $token): void
    {
        ParentAccess::query()->whereKey($accessId)->where('link_token_hash', ParentAccessToken::hash($token))->first()
            ?->forceFill(['class_announced_at' => null])->save();
    }

    private static function day(Carbon $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date->toDateString(), RetentionDates::TIMEZONE);
    }
}
