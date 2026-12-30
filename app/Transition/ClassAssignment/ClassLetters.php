<?php

namespace App\Transition\ClassAssignment;

use App\Access\HouseSight;
use App\Approvals\SchoolApprovals;
use App\Documents\DocumentLogo;
use App\Documents\DocumentPdf;
use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Documents\Letterhead;
use App\Mail\Templates\MailTemplates;
use App\Models\ParentReportItem;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\RegistrySettings;
use App\Transition\GuardianAuthority;
use App\Transition\Parents\ChildAddress;
use App\Transition\Parents\GuardianAddress;
use App\Transition\Process\BoardDecisionLetter;
use App\Transition\Process\EffectivePlacement;
use App\Transition\Process\ProceedingMark;
use App\Transition\RoundLock;
use App\Transition\StudentView;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Briefe «Klassenzuteilung» an die Eltern zum Drucken (#739, U104, Auflagen 2039–2043), je Sek-Klasse oder für alle Klassen. Nie
 * gespeichert, nie versendet. Der Brief nennt Klasse, Schulhaus und Klassenlehrperson, nie Abteilung, Wünsche oder andere Kinder.
 *
 * Wer mit dem Kind an derselben Adresse wohnt, erhält einen gemeinsamen Brief, alle anderen einen eigenen, nur mit ihrer Adresse. Hat
 * niemand eine eigene Adresse, geht ein Brief ohne Namen der Eltern an die Adresse des Kindes (#865).
 *
 * @phpstan-type Letter array{names: list<string>, address: string}
 * @phpstan-type Entry array{student: TransitionStudent, state: string, letters: list<Letter>}
 * @phpstan-type LetterClass array{id: string, name: string, place: string, teacher: string, entries: list<Entry>}
 */
final class ClassLetters
{
    public const ALL = 'alle';

    /** Kinder, die noch keine Sek-Klasse haben */
    public const WITHOUT = 'ohne';

    /** Neutral, ohne Hinweis auf Kind oder Klasse */
    public const FILENAME = 'briefe-uebertritt.pdf';

    public const READY = 'ready';

    /** bereit, aber ohne eigene Adresse der Eltern: an die Adresse des Kindes (#865, Auflage 2226) */
    public const READY_CHILD = 'ready_child';

    /** Stände ohne offenen Punkt */
    public const DONE = [self::READY, self::READY_CHILD];

    /** ein Teil der Personen erhält den Brief, bei den anderen ist die Zustellung offen */
    public const PARTLY = 'partly';

    public const CLARIFY = 'clarify';

    /** Kontaktangaben geschützt und für dieses Konto verborgen (#1012, Auflage 2523) */
    public const PROTECTED = 'protected';

    public const REPORTED = 'reported';

    public const NO_CHILD_ADDRESS = 'no_child_address';

    public const NO_GUARDIAN_ADDRESS = 'no_guardian_address';

    public const PROCEEDING = 'proceeding';

    public const CHANGED = 'changed';

    public const UNASSIGNED = 'unassigned';

    public const LABELS = [
        self::READY => 'Bereit',
        self::READY_CHILD => 'Bereit, an die Adresse des Kindes',
        self::PARTLY => 'Für weitere Personen die Zustellung klären',
        self::CLARIFY => 'Zustellung klären',
        self::PROTECTED => 'Kontaktangaben geschützt: Den Brief druckt die Administration',
        self::REPORTED => 'Adressmeldung der Eltern offen',
        self::NO_CHILD_ADDRESS => 'Adresse des Kindes fehlt',
        self::NO_GUARDIAN_ADDRESS => 'Adresse der Eltern fehlt',
        self::PROCEEDING => 'Zuteilung noch nicht abschliessend',
        self::CHANGED => 'Abteilung seit dem Einteilen geändert, Einteilung prüfen',
        self::UNASSIGNED => 'Noch ohne Klasse',
    ];

    public const NOT_COMPLETED = 'Die Briefe gibt es, sobald die Einteilung abgeschlossen ist.';

    public const ENDED = 'Nach dem Abschluss der Einschulung gibt es keine Briefe mehr: Die Vermerke zur Zustellung sind dann gelöscht.';

    public function __construct(private readonly DocumentPdf $pdf = new DocumentPdf) {}

    /** Warum es (noch) keine Briefe gibt; null = es gibt sie. */
    public static function refusal(TransitionRound $round): ?string
    {
        return match (true) {
            $round->isHeld() => RoundLock::HELD,
            // auch wiedergeöffnet: Der erste Abschluss hat Vermerke wie «kein Elternzugang» schon gelöscht (Auflage 2039)
            $round->isClosed(), $round->reopened_at !== null => self::ENDED,
            $round->placement_completed_at === null => self::NOT_COMPLETED,
            default => null,
        };
    }

    /**
     * Klassen mit ihren Kindern, sortiert nach Schulhaus und Klasse, zuletzt die Kinder ohne Klasse.
     *
     * @param  User|null  $viewer  wer die Briefe druckt; null nur ausserhalb einer Anfrage
     * @return array<string, LetterClass>
     */
    public static function classes(TransitionRound $round, HouseSight $sight, ?User $viewer): array
    {
        $students = ClassAssignmentOverview::students($round, $sight, ['guardians', 'round', 'classAssignment.secondaryClass.house']);
        $blocked = BoardDecisionLetter::withoutAccess($students->modelKeys());
        $reported = self::addressReported($students->modelKeys());
        $proceedings = ProceedingMark::for($round);

        return self::group($students, fn (TransitionStudent $student): array => self::entry($student, $blocked, $reported, $proceedings, $viewer));
    }

    /**
     * Kinder nach Sek-Klasse, sortiert nach Schulhaus und Klasse, zuletzt jene ohne Klasse; auch für {@see ClassAnnouncement}.
     *
     * @template TEntry of array<string, mixed>
     *
     * @param  iterable<TransitionStudent>  $students
     * @param  callable(TransitionStudent): TEntry  $entry
     * @return array<string, array{id: string, name: string, place: string, teacher: string, entries: list<TEntry>}>
     */
    public static function group(iterable $students, callable $entry): array
    {
        $classes = [];
        foreach ($students as $student) {
            $class = $student->classAssignment?->secondaryClass;
            $id = $class->id ?? self::WITHOUT;
            $classes[$id] ??= [
                'id' => $id,
                'name' => $class->name ?? 'Noch ohne Klasse',
                'place' => $class->house->name ?? '',
                'teacher' => trim((string) $class?->teacher_name),
                'entries' => [],
            ];
            $classes[$id]['entries'][] = $entry($student);
        }
        uasort($classes, fn (array $a, array $b): int => [$a['id'] === self::WITHOUT, Str::lower(Str::ascii($a['place']))] <=> [$b['id'] === self::WITHOUT, Str::lower(Str::ascii($b['place']))]
            ?: strnatcasecmp($a['name'], $b['name']));

        return $classes;
    }

    /**
     * Eine Klasse oder «alle»; unbekannt = null.
     *
     * @template TClass of array<string, mixed>
     *
     * @param  array<string, TClass>  $classes
     * @return list<TClass>|null
     */
    public static function select(array $classes, string $id): ?array
    {
        if ($id === self::ALL) {
            return array_values($classes);
        }

        return isset($classes[$id]) ? [$classes[$id]] : null;
    }

    /**
     * Prüfwert über alles, was auf den Briefen steht: Gedruckt wird nur, was die Seite vorher gezeigt hat.
     *
     * @param  list<LetterClass>  $classes
     */
    public static function version(array $classes): string
    {
        return hash('sha256', (string) json_encode(array_map(fn (array $class): array => [
            $class['id'], $class['name'], $class['place'], $class['teacher'],
            array_map(fn (array $e): array => [$e['student']->id, self::childName($e['student']), $e['state'], $e['letters']], $class['entries']),
        ], $classes), JSON_THROW_ON_ERROR));
    }

    /**
     * @param  Collection<int, string>  $blocked  IDs der Personen mit Vermerk «kein Elternzugang» oder widerrufenem Zugang
     * @param  Collection<int, string>  $reported  IDs der Kinder mit offener Meldung zur Adresse
     * @return Entry
     */
    private static function entry(TransitionStudent $student, Collection $blocked, Collection $reported, ProceedingMark $proceedings, ?User $viewer): array
    {
        $state = self::excluded($student, $proceedings)
            ?? ($viewer !== null && StudentView::contactsHidden($viewer, $student) ? self::PROTECTED : null);
        if ($state !== null) {
            return ['student' => $student, 'state' => $state, 'letters' => []];
        }
        [$letters, $state] = self::letters($student, $blocked, $reported->contains($student->id));

        return [
            'student' => $student,
            'state' => $letters !== [] && $state === self::CLARIFY ? self::PARTLY : $state,
            'letters' => $letters,
        ];
    }

    /** Warum die Klasse dieses Kindes noch nicht mitgeteilt wird (Auflagen 2041, 2046); null = sie wird es. */
    public static function excluded(TransitionStudent $student, ProceedingMark $proceedings): ?string
    {
        $assignment = $student->classAssignment;
        $placement = EffectivePlacement::of($student);

        return match (true) {
            $assignment?->secondaryClass === null => self::UNASSIGNED,
            $placement === null, $proceedings->of($student)['open'] !== null => self::PROCEEDING,
            $assignment->division_at_assignment !== $placement->division->value => self::CHANGED,
            default => null,
        };
    }

    /**
     * Je Adresse ein Brief. Ein Vermerk gilt für alle an dieser Adresse, denn der Brief läge sonst auch im Briefkasten der gesperrten
     * Person; ist deren Adresse unbekannt, gibt es keinen. Wohnt niemand beim Kind, ist eine der Adressen vermutlich veraltet, etwa nach
     * einer übernommenen Meldung der Eltern: Sie ändert nur die Adresse des Kindes (Auflage 2040).
     *
     * Einen Grund nennt die Liste nur, wenn eine Angabe fehlt und niemand einen Vermerk hat: «Zustellung klären» nennt keinen Vermerk.
     *
     * @param  Collection<int, string>  $blocked
     * @return array{0: list<Letter>, 1: string} Briefe und Stand; «Zustellung klären», wenn sie bei jemandem offen ist
     */
    private static function letters(TransitionStudent $student, Collection $blocked, bool $reported): array
    {
        $home = ChildAddress::key($student->street_address, $student->postal_code);
        $groups = [];
        $held = [];
        $guardians = $student->guardians->reject(fn (TransitionGuardian $g): bool => $g->authority === GuardianAuthority::None);
        foreach ($student->guardians->sortBy('position') as $guardian) {
            $details = (array) $guardian->details;
            $key = ChildAddress::key($details['street_address'] ?? null, $details['postal_code'] ?? null);
            // wer nicht berechtigt ist, steht auf keinem Brief; ein Vermerk gilt trotzdem für die Adresse (#938)
            if ($guardian->authority !== GuardianAuthority::None) {
                $groups[$key][] = $guardian;
            }
            if ($guardian->no_delivery_at !== null || $blocked->contains($guardian->id)) {
                $held[] = $key;
            }
        }
        if ($groups === [] || in_array('', $held, true)) {
            return [[], self::CLARIFY];
        }
        $neutral = $held !== [] || $student->contact_protected_at !== null;
        if ($reported) {
            return [[], $neutral ? self::CLARIFY : self::REPORTED];
        }
        if (GuardianAddress::ofChild($student) === '') {
            return [[], $neutral ? self::CLARIFY : self::NO_CHILD_ADDRESS];
        }
        if (! $neutral && $guardians->every(self::withoutAddress(...))) {
            return [[['names' => ['An die Erziehungsberechtigten von '.self::childName($student)], 'address' => GuardianAddress::ofChild($student)]], self::READY_CHILD];
        }
        if (! isset($groups[$home])) {
            return [[], ! $neutral && isset($groups['']) ? self::NO_GUARDIAN_ADDRESS : self::CLARIFY];
        }
        $letters = [];
        $state = self::READY;
        foreach ($groups as $key => $guardians) {
            $key = (string) $key;
            $address = $key === $home ? GuardianAddress::ofChild($student) : GuardianAddress::of($guardians[0]);
            // «Kontaktangaben geschützt» (#884): Klasse und Schulhaus gehen nur an die Adresse des Kindes
            if ($key === '' || $address === '' || ($key !== $home && $student->contact_protected_at !== null) || array_any($held, fn (string $other): bool => self::similar($key, $other)) || array_any($guardians, self::hasCareOf(...))) {
                $state = self::CLARIFY;

                continue;
            }
            $letters[] = ['names' => array_map(GuardianAddress::name(...), $guardians), 'address' => $address];
        }

        return [$letters, $state];
    }

    /**
     * Gleich oder nur anders geschrieben («CH-8001», «2. Stock, Musterweg 1»): im Zweifel derselbe Briefkasten. Bewusst lockerer als
     * ChildAddress::key, an dem die Sichtbarkeit im Elternzugang hängt.
     */
    private static function similar(string $a, string $b): bool
    {
        [$postalA, $streetA] = explode('|', $a, 2) + ['', ''];
        [$postalB, $streetB] = explode('|', $b, 2) + ['', ''];

        return preg_replace('/\D+/', '', $postalA) === preg_replace('/\D+/', '', $postalB)
            && (str_contains($streetA, $streetB) || str_contains($streetB, $streetA));
    }

    /** Gar nichts erfasst, auch kein «c/o»: Die Klassenliste nannte nur die Adresse des Kindes (#865). */
    private static function withoutAddress(TransitionGuardian $guardian): bool
    {
        $details = (array) $guardian->details;

        return array_all(['street_address', 'postal_code', 'locality', 'care_of'], fn (string $field): bool => trim((string) ($details[$field] ?? '')) === '');
    }

    /** Mit «c/o» gehört der Brief an jemand anderen: von Hand schreiben. */
    private static function hasCareOf(TransitionGuardian $guardian): bool
    {
        $careOf = ((array) $guardian->details)['care_of'] ?? null;

        return is_string($careOf) && trim($careOf) !== '';
    }

    /**
     * Kinder mit einer noch nicht entschiedenen Meldung der Eltern zur Adresse.
     *
     * @param  array<int, string>  $studentIds
     * @return Collection<int, string>
     */
    private static function addressReported(array $studentIds): Collection
    {
        return ParentReportItem::query()->whereIn('transition_student_id', $studentIds)->where('status', ParentReportItem::OPEN)
            ->whereIn('field', ['street_address', 'postal_code', 'locality'])->pluck('transition_student_id')->values();
    }

    /**
     * Angaben der Schule, die im Brief fehlen; mit ihnen trägt er «ENTWURF».
     *
     * @return list<string>
     */
    public static function gaps(TransitionRound $round): array
    {
        $missing = array_diff(
            DocumentTemplates::missing(DocumentTemplates::text(DocumentTemplateCatalog::CLASS_ASSIGNMENT), self::common($round), false),
            DocumentTemplateCatalog::CLASS_ASSIGNMENT_PLACEHOLDERS,
        );

        return array_values(array_map(fn (string $name): string => DocumentTemplateCatalog::describe($name, true)[0], $missing));
    }

    /** @return array<string, string> Werte, die in allen Briefen gleich sind */
    private static function common(TransitionRound $round): array
    {
        return MailTemplates::schoolValues() + [
            'schuljahr' => $round->school_year_start.'/'.substr((string) ($round->school_year_start + 1), -2),
            'ort' => RegistrySettings::schoolPlace(),
            'datum' => now('Europe/Zurich')->format('d.m.Y'),
        ];
    }

    /**
     * Alle Briefe der gewählten Klassen in einer Datei, jeder ab einer neuen Seite.
     *
     * @param  list<LetterClass>  $classes
     */
    public function pdf(TransitionRound $round, array $classes): string
    {
        $text = DocumentTemplates::text(DocumentTemplateCatalog::CLASS_ASSIGNMENT);
        $common = self::common($round);
        $draft = DocumentTemplates::openPoints($text) !== [] || ! SchoolApprovals::templateApproved(DocumentTemplateCatalog::CLASS_ASSIGNMENT);
        $documents = [];
        foreach ($classes as $class) {
            // ohne erfasste Klassenlehrperson fällt die Zeile weg, statt eine Lücke zu zeigen (Auflage 2042)
            $body = $class['teacher'] !== '' ? $text : self::withoutTeacher($text);
            foreach ($class['entries'] as $entry) {
                foreach ($entry['letters'] as $letter) {
                    $values = $common + [
                        'eltern_name' => implode("\n", $letter['names']),
                        'eltern_adresse' => $letter['address'],
                        'kind_name' => self::childName($entry['student']),
                        'sek_klasse' => $class['name'],
                        'sek_schulhaus' => $class['place'],
                        'sek_klassenlehrperson' => $class['teacher'],
                    ];
                    $draft = $draft || DocumentTemplates::missing($body, $values, false) !== [];
                    $documents[] = DocumentTemplates::blocks($body, $values, false);
                }
            }
        }
        $title = 'Übertritt '.$common['schuljahr'];

        return $this->pdf->renderAll($documents, [
            'title' => $title,
            'sender' => $common['schule'],
            'footer' => $title,
            'draft' => $draft,
            'parties' => [],
            'logo' => DocumentLogo::current(),
            'paper' => Letterhead::current(),
        ]);
    }

    /** @param  list<LetterClass>  $classes */
    public static function count(array $classes): int
    {
        return array_sum(array_map(fn (array $class): int => array_sum(array_map(fn (array $e): int => count($e['letters']), $class['entries'])), $classes));
    }

    private static function withoutTeacher(string $text): string
    {
        return implode("\n", array_filter(explode("\n", $text), fn (string $line): bool => ! str_contains($line, '{sek_klassenlehrperson}')));
    }

    private static function childName(TransitionStudent $student): string
    {
        return trim($student->given_name.' '.$student->family_name);
    }
}
