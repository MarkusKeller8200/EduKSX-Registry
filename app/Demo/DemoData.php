<?php

namespace App\Demo;

use App\Models\BoardHearing;
use App\Models\ConversationAppointment;
use App\Models\PlacementDecision;
use App\Models\PlacementWish;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondaryHouseRule;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\SecondTalkPlan;
use App\Models\SecondTalkRequest;
use App\Models\SecondTalkTeacher;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\SendingSchoolHead;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Support\RegistrySettings;
use App\Testing\TestMode;
use App\Transition\ClassStatus;
use App\Transition\Form\ReviewCause;
use App\Transition\Handover\HandoverConsent;
use App\Transition\ParentConsent;
use App\Transition\Planning\PlanningChecklist;
use App\Transition\Process\WishKind;
use App\Transition\Process\WishOutcome;
use App\Transition\Process\WishReason;
use App\Transition\ReopenReason;
use App\Transition\RoundStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Engine\Secure;
use Random\Randomizer;

/**
 * Zufallsdaten der Demo (#240, `registry:demo-daten`, Auflage 824): erfundene Primarschulgemeinden, Schulhäuser,
 * Klassenlehrpersonen und eine laufende Einschulung mit Kindern in allen Ständen (Liste offen, Formular in Arbeit bzw.
 * abgeschlossen, ZE1, Zweitgespräch geplant, ZE2, Entscheid der Schulpflege, nicht eintretend, Klasseneinteilung),
 * dazu die Testpersonen. Damit zeigt jede Seite der Demo Inhalt.
 *
 * Nur erfundene Werte: Namen aus festen Listen (die Anwendung enthält Faker nur in der Entwicklung, deshalb keine
 * Faker-Abhängigkeit im Image), E-Mails nur unter `.example` (RFC 2606), Telefonnummern im ungültigen Bereich
 * «+41 00», keine AHV-Nummer, keine Scans und keine Rückseite (K4). Nie Daten aus Produktion oder dev. Mit festem
 * Seed entsteht immer derselbe Bestand (Tests).
 */
final class DemoData
{
    /** Domain der erfundenen Sek-Lehrpersonen; in der Demo freigegeben (DemoMode) */
    public const SECONDARY_DOMAIN = 'sek-beispiel.example';

    public const DEFAULT_CHILDREN = 75;

    public const MIN_CHILDREN = 10;

    public const MAX_CHILDREN = 200;

    /** Erfundener Ort der Beispielschule (DemoMode::applyConfig). */
    public const PLACE = 'Musterhausen';

    /** Primarschulgemeinden (ohne echten Ortsnamen): Name → [Schulhäuser, Domain]. */
    public const MUNICIPALITIES = [
        'Primarschule Ahorn' => [['Schulhaus Ahornweg', 'Schulhaus Erlenhof'], 'primar-ahorn.example'],
        'Primarschule Linde' => [['Schulhaus Lindenplatz'], 'primar-linde.example'],
        'Primarschule Birke' => [['Schulhaus Birkenrain'], 'primar-birke.example'],
    ];

    /** Schulhäuser der Sekundarschule mit ihren Klassen (Abteilung je Klasse). */
    public const SECONDARY_HOUSES = [
        'Schulhaus Bachwiese' => ['1a' => 'A', '1b' => 'B', '1c' => 'C'],
        'Schulhaus Sonnenberg' => ['1d' => 'A', '1e' => 'B', '1f' => 'C'],
    ];

    private const GIVEN_NAMES = [
        'Lina', 'Mia', 'Emma', 'Lea', 'Sofia', 'Elena', 'Lara', 'Nina', 'Alina', 'Leonie', 'Ella', 'Zoe', 'Laura', 'Sara',
        'Anna', 'Mila', 'Jana', 'Elin', 'Amélie', 'Chiara', 'Noah', 'Liam', 'Luca', 'Leon', 'Elias', 'Matteo', 'Levin',
        'Nico', 'Gian', 'Jonas', 'Samuel', 'Lio', 'Julian', 'David', 'Ben', 'Tim', 'Finn', 'Aaron', 'Dario', 'Ilias',
        'Arian', 'Malik', 'Yanis', 'Rafael', 'Nora', 'Aurora', 'Hanna', 'Selina',
    ];

    private const FAMILY_NAMES = [
        'Müller', 'Meier', 'Schmid', 'Keller', 'Weber', 'Huber', 'Schneider', 'Steiner', 'Fischer', 'Gerber', 'Brunner',
        'Baumann', 'Frei', 'Zimmermann', 'Moser', 'Widmer', 'Wyss', 'Graf', 'Roth', 'Suter', 'Baumgartner', 'Bachmann',
        'Studer', 'Bühler', 'Kälin', 'Lüthi', 'Hofer', 'Kunz', 'Lehmann', 'Marti', 'Ammann', 'Bucher', 'Hess', 'Egli',
        'Arnold', 'Bosshard', 'Koller', 'Ferrari', 'Rossi', 'Bianchi', 'Da Silva', 'Ferreira', 'Berisha', 'Krasniqi',
        'Yilmaz', 'Nguyen', 'Rexhepi', 'Haller', 'Vogel', 'Sommer',
    ];

    private const STREETS = ['Musterweg', 'Ahornweg', 'Lindenstrasse', 'Bachweg', 'Sonnenrain', 'Wiesenstrasse', 'Gartenweg', 'Rebenstrasse'];

    /** Nationalität und Erstsprache (Codes wie im Import). */
    private const ORIGINS = [['CH', 'de'], ['CH', 'de'], ['CH', 'de'], ['CH', 'de'], ['DE', 'de'], ['IT', 'it'], ['PT', 'pt'], ['XK', 'sq'], ['CH', 'fr']];

    /** Stand der Kinder je Profil einer Klasse: Stand → Gewicht. */
    private const PROFILES = [
        'submitted' => ['ze1' => 66, 'ze2' => 18, 'board' => 16],
        'in_progress' => ['open' => 20, 'draft' => 40, 'ze1' => 40],
        'link_sent' => ['open' => 65, 'draft' => 35],
        'pending' => ['open' => 100],
    ];

    /** Klassen: Gemeinde, Schulhaus-Index, Klassenname, Profil. */
    private const CLASSES = [
        ['Primarschule Ahorn', 0, '6a', 'submitted'],
        ['Primarschule Ahorn', 1, '6b', 'in_progress'],
        ['Primarschule Linde', 0, '6a', 'submitted'],
        ['Primarschule Linde', 0, '6b', 'link_sent'],
        ['Primarschule Birke', 0, '6', 'pending'],
    ];

    private Randomizer $random;

    private Carbon $today;

    /** @var array<string, int> vergebene Namen, damit keine Doppel entstehen */
    private array $used = [];

    private int $reviewed = 0;

    private int $talks = 0;

    /** @var list<SecondTalkTeacher> wählbare Lehrpersonen für Zweitgespräche */
    private array $talkTeachers = [];

    private function __construct(?int $seed)
    {
        $this->random = new Randomizer($seed !== null ? new Mt19937($seed) : new Secure);
        $this->today = Carbon::today('Europe/Zurich');
    }

    /** Erzeugt den ganzen Bestand in der aktuellen Datenbank; gibt die Einschulung zurück. */
    public static function generate(?int $seed = null, int $children = self::DEFAULT_CHILDREN): TransitionRound
    {
        $children = max(self::MIN_CHILDREN, min(self::MAX_CHILDREN, $children));

        return DB::transaction(fn (): TransitionRound => (new self($seed))->run($children));
    }

    /** Schuljahr der laufenden Einschulung: ab August die übernächste, sonst die nächste Sekundarschulzeit. */
    public static function schoolYear(?Carbon $today = null): int
    {
        $today ??= Carbon::today('Europe/Zurich');

        return $today->month >= 8 ? $today->year + 1 : $today->year;
    }

    private function run(int $children): TransitionRound
    {
        $year = self::schoolYear($this->today);
        $round = new TransitionRound;
        $round->forceFill([
            'name' => TransitionRound::defaultName($year),
            'school_year_start' => $year,
            'status' => RoundStatus::Open->value,
            'info_event_on' => $this->date(-60),
            'info_event_place' => '19.00 Uhr, Aula Schulhaus Musterhausen',
            'parent_dates_published_at' => now(),
            'submission_due_on' => $this->date(21),
            'second_talk_report_due_on' => $this->date(28),
            'second_talks_from_on' => $this->date(35),
            'second_submission_due_on' => $this->date(70),
            'links_valid_until_on' => $this->date(150),
            'board_meeting_on' => $this->date(90),
        ])->save();

        $schools = $this->municipalities($round);
        $houses = $this->secondaryHouses($round);
        $this->secondTalkTeachers($round);
        $this->houseRules($round, $schools);

        // Kinder auf die Klassen verteilen (gleichmässig, Rest auf die ersten Klassen)
        $count = count(self::CLASSES);
        foreach (self::CLASSES as $index => [$municipality, $schoolIndex, $name, $profile]) {
            $size = intdiv($children, $count) + ($index < $children % $count ? 1 : 0);
            $this->transitionClass($round, $schools[$municipality][$schoolIndex], $name, $profile, $size, $houses);
        }

        $this->wishes($round);
        TestMode::personas();
        $this->houseHead();
        $this->planning($round);

        return $round;
    }

    /**
     * Klassenlehrpersonen der Sek und einige Wünsche (#704, #705), am Schluss, damit die Zufallsfolge der Kinder gleich bleibt:
     * ein gegenseitiger Wunsch, ein Widerspruch, dazu Schulhaus und Lehrperson. Eingeteilte Kinder zuerst, damit die
     * Erfüllung etwas zeigt.
     */
    private function wishes(TransitionRound $round): void
    {
        $classes = SecondaryClass::query()->where('transition_round_id', $round->id)->orderBy('name')->get();
        foreach ($classes as $class) {
            [$given, $family] = $this->name();
            $class->update(['teacher_name' => $given.' '.$family]);
        }
        $children = TransitionStudent::query()->where('transition_round_id', $round->id)->entering()->with('classAssignment')->orderBy('id')->get()
            ->sortBy(fn (TransitionStudent $s): int => $s->classAssignment !== null ? 0 : 1)->values();
        $assigned = $children->first()?->classAssignment;
        $wishes = [
            [0, WishKind::SchoolHouse, ['secondary_school_house_id' => ($assigned ?? $classes->first())?->secondary_school_house_id], WishOutcome::Considered],
            [1, WishKind::WithStudent, ['target_student_id' => $children->get(2)?->id], WishOutcome::Open],
            [2, WishKind::WithStudent, ['target_student_id' => $children->get(1)?->id], WishOutcome::Open],
            [3, WishKind::WithStudent, ['target_student_id' => $children->get(4)?->id], WishOutcome::Open],
            [4, WishKind::NotWithStudent, ['target_student_id' => $children->get(3)?->id], WishOutcome::Open],
            [5, WishKind::WithTeacher, ['teacher_name' => $classes->first()?->teacher_name], WishOutcome::Open],
        ];
        foreach ($wishes as [$index, $kind, $values, $outcome]) {
            $child = $children->get($index);
            if ($child === null || in_array(null, $values, true)) {
                continue;
            }
            $wish = new PlacementWish;
            $wish->forceFill($values + [
                'transition_student_id' => $child->id,
                'kind' => $kind->value,
                'received_on' => $this->date(-$this->random->getInt(3, 30)),
                'source' => $index === 3 ? PlacementWish::SOURCE_EMAIL : PlacementWish::SOURCE_SCHOOL,
                'reason_code' => $index === 3 ? WishReason::Siblings->value : null,
                'outcome' => $outcome->value,
            ])->save();
        }
    }

    /** Die eröffnete Demo-Einschulung hat eine bestätigte Planung (#571), soweit das ohne Testmail geht. */
    private function planning(TransitionRound $round): void
    {
        $persona = User::query()->where('email', 'test.admin@'.TestMode::PERSONA_DOMAIN)->first();
        if ($persona === null) {
            return;
        }
        // nur fehlende Termine: die auf «heute» bezogenen Daten der Demo bleiben
        $dates = array_filter(RegistrySettings::roundDefaults($round->school_year_start), fn (string $field): bool => $round->getAttribute($field) === null, ARRAY_FILTER_USE_KEY);
        $round->forceFill($dates + [
            'administration_contact_id' => $persona->id, 'technology_contact_id' => $persona->id, 'mail_test_simulated_at' => Carbon::now(),
        ])->save();
        foreach (PlanningChecklist::evaluate($round) as $point) {
            if ($point['missing'] === []) {
                PlanningChecklist::confirm($round, $point['key'], $persona, (string) $point['fingerprint']);
            }
        }
    }

    /** @return array<string, list<SendingSchool>> */
    private function municipalities(TransitionRound $round): array
    {
        $schools = [];
        $order = 10;
        foreach (self::MUNICIPALITIES as $name => [$houses, $domain]) {
            $municipality = new SendingMunicipality;
            $municipality->forceFill([
                'name' => $name,
                'sort_order' => $order,
                'domain' => $domain,
                'contact_email' => 'schulverwaltung@'.$domain,
                'contact_phone' => '+41 00 000 00 '.sprintf('%02d', $order),
            ])->save();
            $order += 10;
            foreach ($houses as $house) {
                $schools[$name][] = $school = SendingSchool::query()->create(['sending_municipality_id' => $municipality->id, 'name' => $house]);
                [$given, $family] = $this->name();
                SendingSchoolHead::query()->create([
                    'transition_round_id' => $round->id, 'sending_school_id' => $school->id,
                    'given_name' => $given, 'family_name' => $family, 'email' => self::mailLocal($given, $family).'@'.$domain,
                ]);
            }
        }

        return $schools;
    }

    /** @return array<string, SecondaryClass> Klassenname → Klasse */
    private function secondaryHouses(TransitionRound $round): array
    {
        $classes = [];
        $order = 0;
        foreach (self::SECONDARY_HOUSES as $houseName => $houseClasses) {
            $house = new SecondarySchoolHouse;
            $house->forceFill(['name' => $houseName, 'sort_order' => $order++])->save();
            $sort = 0;
            foreach ($houseClasses as $className => $division) {
                $classes[$className] = SecondaryClass::query()->create([
                    'transition_round_id' => $round->id,
                    'secondary_school_house_id' => $house->id,
                    'name' => $className,
                    'division' => $division,
                    'sort_order' => $sort++,
                ]);
            }
        }

        return $classes;
    }

    /** Testperson «Schulleitung» führt das erste Schulhaus (#439). */
    private function houseHead(): void
    {
        $head = User::query()->where('email', 'test.schulleitung@'.TestMode::PERSONA_DOMAIN)->value('id');
        $house = SecondarySchoolHouse::query()->orderBy('sort_order')->value('id');
        if ($head !== null && $house !== null) {
            SecondarySchoolHouseHead::query()->where('user_id', $head)->delete();
            (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $house, 'user_id' => $head])->save();
        }
    }

    /**
     * Schulhausregeln und Klassengrössen (#709): ein Primarschulhaus bleibt ohne Regel.
     *
     * @param  array<string, list<SendingSchool>>  $schools
     */
    private function houseRules(TransitionRound $round, array $schools): void
    {
        $houses = SecondarySchoolHouse::query()->ordered()->pluck('id')->all();
        foreach (array_slice(array_merge(...array_values($schools)), 0, -1) as $index => $school) {
            (new SecondaryHouseRule)->forceFill([
                'transition_round_id' => $round->id,
                'sending_school_id' => $school->id,
                'secondary_school_house_id' => $houses[$index % count($houses)],
            ])->save();
        }
        $round->forceFill(['planned_class_sizes' => ['A' => 22, 'B' => 18, 'C' => 14]])->save();
    }

    /** @param array<string, SecondaryClass> $secondary */
    private function transitionClass(TransitionRound $round, SendingSchool $school, string $name, string $profile, int $size, array $secondary): void
    {
        $class = TransitionClass::query()->create([
            'transition_round_id' => $round->id,
            'sending_school_id' => $school->id,
            'name' => $name,
            'status' => match ($profile) {
                'submitted' => ClassStatus::Submitted->value,
                'in_progress' => ClassStatus::InProgress->value,
                'link_sent' => ClassStatus::LinkSent->value,
                default => ClassStatus::Pending->value,
            },
        ]);
        $domain = self::MUNICIPALITIES[$school->municipality->name][1] ?? 'primar.example';
        [$given, $family] = $this->name();
        $teacher = TransitionTeacher::query()->create([
            'transition_round_id' => $round->id,
            'given_name' => $given,
            'family_name' => $family,
            'email' => self::mailLocal($given, $family).'@'.$domain,
            'phone' => '+41 00 000 '.sprintf('%02d %02d', $this->random->getInt(10, 99), $this->random->getInt(10, 99)),
        ]);
        TransitionClassTeacher::query()->create(['transition_class_id' => $class->id, 'transition_teacher_id' => $teacher->id]);

        for ($i = 0; $i < $size; $i++) {
            $stage = $this->pick(self::PROFILES[$profile]);
            // ein Kind tritt nicht in die Sekundarschule ein (#67), nur in einer abgeschlossenen Klasse
            if ($profile === 'submitted' && $i === $size - 1 && $name === '6a' && $school->municipality->name === 'Primarschule Ahorn') {
                $stage = 'not_entering';
            }
            // Zweitgespräche in jedem Stand vor dem ZE2 (#702): Das Formular ist noch in Arbeit
            if ($profile === 'in_progress' && $size >= 10 && $i < 6) {
                $stage = 'second_talk';
            }
            $this->student($round, $class, $stage, $secondary, $profile === 'submitted');
        }
    }

    /** @param array<string, SecondaryClass> $secondary */
    private function student(TransitionRound $round, TransitionClass $class, string $stage, array $secondary, bool $assign): void
    {
        [$given, $family] = $this->name();
        [$nationality, $language] = $this->random->shuffleArray(self::ORIGINS)[0];
        $year = $round->school_year_start - 13 + $this->random->getInt(0, 1);
        $student = TransitionStudent::query()->create([
            'transition_class_id' => $class->id,
            'transition_round_id' => $round->id,
            'family_name' => $family,
            'given_name' => $given,
            'born_on' => sprintf('%04d-%02d-%02d', $year, $this->random->getInt(1, 12), $this->random->getInt(1, 28)),
            // keine AHV-Nummer in der Demo (Auflage 824)
            'social_security_number' => null,
            'nationality_code' => $nationality,
            'first_language_code' => $language,
            'street_address' => self::STREETS[$this->random->getInt(0, count(self::STREETS) - 1)].' '.$this->random->getInt(1, 60),
            'postal_code' => '8888',
            'locality' => self::PLACE,
            'phone' => '+41 00 000 '.sprintf('%02d %02d', $this->random->getInt(10, 99), $this->random->getInt(10, 99)),
        ]);
        $this->guardians($student, $family);

        if ($stage === 'not_entering') {
            $student->forceFill(['not_entering_at' => $this->today->copy()->subDays(10)])->save();

            return;
        }
        if ($stage === 'open') {
            if ($this->random->getInt(0, 3) === 0) {
                $this->appointment($student, $class);
            }

            return;
        }

        $division = $this->pick(['A' => 50, 'B' => 35, 'C' => 15]);
        $talk = $this->date(-$this->random->getInt(5, 40));
        $form = new TransitionForm;
        $form->forceFill([
            'transition_student_id' => $student->id,
            'is_registered_gymnasium' => $division === 'A' && $this->random->getInt(0, 4) === 0,
            'remarks' => $this->random->getInt(0, 3) === 0 ? 'Erfundene Bemerkung für die Demo.' : null,
        ]);
        if ($stage === 'draft') {
            $form->save();
            $this->appointment($student, $class);
            $this->decision($student, 1, $division, null, null, false);

            return;
        }
        if ($stage === 'second_talk') {
            $form->save();
            $this->decision($student, 1, $division, ParentConsent::Disagreed, $talk, false);
            $this->secondTalk($round, $student);

            return;
        }
        $form->forceFill(['submitted_at' => $this->dateTime(-$this->random->getInt(1, 20)), 'data_checked_at' => $this->dateTime(-21)])->save();
        // Einwilligung zu weiteren Angaben (#1081); ohne sie löschte sie der tägliche Lauf auch in der Demo
        $student->forceFill(['handover_informed_at' => $this->dateTime(-21)])->save();
        $student->guardians()->where('position', 1)->firstOrFail()
            ->forceFill(['handover_consent' => true, 'handover_answered_at' => $this->dateTime(-20), 'handover_text' => HandoverConsent::TEXT])->save();

        $agreedFirst = $stage === 'ze1';
        $this->decision($student, 1, $division, $agreedFirst ? ParentConsent::Agreed : ParentConsent::Disagreed, $talk, true);
        $final = $agreedFirst ? $division : null;

        if ($stage === 'ze2' || $stage === 'board') {
            $this->talkPlan($student, $this->talkTeachers[$this->talks++ % count($this->talkTeachers)], true, -$this->random->getInt(5, 9));
            $second = $division === 'C' ? 'B' : ($division === 'B' ? $this->pick(['A' => 1, 'C' => 1]) : 'B');
            $agreedSecond = $stage === 'ze2';
            $this->decision($student, 2, $second, $agreedSecond ? ParentConsent::Agreed : ParentConsent::Disagreed, $this->date(-$this->random->getInt(1, 4)), true);
            $final = $agreedSecond ? $second : null;
        }
        if ($stage === 'board') {
            $board = new PlacementDecision;
            $decided = $this->random->getInt(0, 2) > 0;
            $board->forceFill([
                'transition_student_id' => $student->id,
                'stage' => 3,
                'status' => 'submitted',
                'division' => $decided ? $division : null,
                'referred_on' => $this->date(-3),
                'referral_responsible' => 'primary_head',
                'referral_recorded_at' => $this->date(-3),
                'decided_on' => $decided ? $this->date(-2) : null,
                'hearing_held_on' => $decided ? $this->date(-2) : null,
                'notified_on' => $decided && $this->random->getInt(0, 1) === 1 ? $this->date(-1) : null,
                'decision_reference' => $decided ? 'SP-'.$round->school_year_start.'-'.sprintf('%03d', $this->random->getInt(1, 999)) : null,
            ])->save();
            $final = $decided ? $division : null;
            // noch nicht entschieden: Anhörung der Eltern geplant (#706)
            if (! $decided) {
                BoardHearing::query()->create([
                    'transition_student_id' => $student->id,
                    'scheduled_at' => $this->today->copy()->addDays(8)->setTime(16, 0),
                    'place' => 'Sitzungszimmer 1',
                    'school_head_name' => 'Erika Muster',
                    'school_head_email' => 'erika.muster@'.$student->municipality->domain,
                    'secondary_teacher_name' => 'Paul Muster',
                    'secondary_teacher_email' => 'paul.muster@sek-beispiel.example',
                ]);
            }
        }

        $this->review($form, ! $assign && $stage === 'ze1');

        // Klasseneinteilung für Kinder mit feststehender Abteilung in abgeschlossenen Klassen
        if ($assign && $final !== null && $this->random->getInt(0, 4) > 0) {
            $candidates = array_values(array_filter($secondary, fn (SecondaryClass $c): bool => $c->division === $final));
            $target = $candidates[$this->random->getInt(0, count($candidates) - 1)];
            $assignment = new SecondaryClassAssignment;
            $assignment->forceFill([
                'transition_round_id' => $round->id,
                'transition_student_id' => $student->id,
                'secondary_school_house_id' => $target->secondary_school_house_id,
                'secondary_class_id' => $target->id,
                'division_at_assignment' => $final,
                'assigned_at' => $this->dateTime(-1),
            ])->save();
        }
    }

    /** Lehrpersonen der Sek für Zweitgespräche; die letzte übernimmt eine 1. Klasse und ist nicht wählbar (#702). */
    private function secondTalkTeachers(TransitionRound $round): void
    {
        $houses = SecondarySchoolHouse::query()->orderBy('sort_order')->pluck('id')->all();
        foreach ([['A,B', 'Mo und Do ab 15 Uhr'], ['B,C', 'Mi ab 14 Uhr'], ['A', null], ['B', null]] as $index => [$divisions, $availability]) {
            [$given, $family] = $this->name();
            $email = self::mailLocal($given, $family).'@'.self::SECONDARY_DOMAIN;
            $teacher = new SecondTalkTeacher;
            $teacher->forceFill([
                'transition_round_id' => $round->id,
                'name' => $given.' '.$family,
                'email' => $email,
                'email_hash' => SecondTalkTeacher::emailHash($email),
                'availability' => $availability,
                'secondary_school_house_id' => $houses[$index % count($houses)],
                'divisions' => $divisions,
                'takes_first_class' => $index === 3,
            ])->save();
            if ($index < 3) {
                $this->talkTeachers[] = $teacher;
            }
        }
    }

    /** Zweitgespräch der Reihe nach: nur erfasst, angefragt, Lehrperson zugewiesen, mitgeteilt, Termin geplant. */
    private function secondTalk(TransitionRound $round, TransitionStudent $student): void
    {
        $turn = $this->talks++ % 6;
        if ($turn > 0) {
            (new SecondTalkRequest)->forceFill([
                'transition_round_id' => $round->id,
                'transition_student_id' => $student->id,
                'message' => 'Die Eltern sind mit dem Zuteilungsentscheid 1 nicht einverstanden. Bitte eine Lehrperson der Sekundarschule zuweisen.',
                'requested_at' => $this->dateTime(-$turn - 7),
            ])->save();
        }
        if ($turn < 3) {
            return;
        }
        $this->talkPlan($student, $this->talkTeachers[$turn % count($this->talkTeachers)], $turn > 3, $turn === 5 ? $this->random->getInt(36, 50) : null);
    }

    private function talkPlan(TransitionStudent $student, SecondTalkTeacher $teacher, bool $notified, ?int $day): void
    {
        $plan = SecondTalkPlan::query()->create([
            'transition_student_id' => $student->id,
            'secondary_teacher_name' => $teacher->name,
            'secondary_teacher_email' => $teacher->email,
            'scheduled_at' => $day === null ? null : $this->dateTime($day, $this->random->getInt(13, 17)),
            'place' => $day === null ? null : array_key_first(self::SECONDARY_HOUSES).', Zimmer '.$this->random->getInt(1, 30),
        ]);
        if ($notified) {
            // ohne Modell: Der Stand der Mitteilung zählt nicht als Änderung
            DB::table('second_talk_plans')->where('id', $plan->id)->update([
                'notified_at' => $this->dateTime(min(-1, ($day ?? 0) - 7)), 'notified_version' => $plan->refresh()->lock_version,
            ]);
        }
    }

    /**
     * Prüfstand der Schulverwaltung (#691), der Reihe nach verteilt. Eine Rückfrage nur in einer Klasse in Arbeit, weil sie
     * das Formular und mit ihm die Klasse wieder öffnet.
     */
    private function review(TransitionForm $form, bool $query): void
    {
        $turn = ++$this->reviewed % 7;
        if ($query && $turn % 2 === 1) {
            $form->forceFill(['submitted_at' => null, 'reopened_at' => $this->dateTime(-1), 'reopen_reason_category' => ReopenReason::Supplement->value, 'review_cause' => ReviewCause::Query])->save();
            PlacementDecision::query()->where('transition_student_id', $form->transition_student_id)->get()
                ->each(fn (PlacementDecision $d) => $d->forceFill(['status' => 'draft', 'submitted_at' => null])->save());

            return;
        }
        $form->forceFill(match ($turn) {
            1, 4 => ['reviewed_at' => $this->dateTime(-1)],
            2 => ['reopened_at' => $this->dateTime(-1), 'reopen_reason_category' => ReopenReason::Supplement->value, 'review_cause' => ReviewCause::Query],
            6 => ['review_cause' => ReviewCause::Change],
            default => [],
        })->save();
    }

    private function decision(TransitionStudent $student, int $stage, string $division, ?ParentConsent $consent, ?string $held, bool $submitted): void
    {
        $decision = new PlacementDecision;
        $decision->forceFill([
            'transition_student_id' => $student->id,
            'stage' => $stage,
            'status' => $submitted ? 'submitted' : 'draft',
            'division' => $division,
            'decided_place' => self::PLACE,
            'conversation_mode' => $stage === 1 ? 'in_person' : null,
            'conversation_held_on' => $held,
            'conversation_remark' => $held !== null ? 'Erfundene Bemerkung zum Gespräch.' : null,
            'guardians_present' => $held !== null && $student->guardians()->count() === 2 ? '1,2' : null,
            'parent_consent' => $consent?->value,
            'parent_division' => $stage === 1 && $consent === ParentConsent::Disagreed ? ($division === 'C' ? 'B' : 'A') : null,
            'parents_declared_on' => $consent !== null ? $held : null,
            'parents_declared_place' => $consent !== null ? self::PLACE : null,
            'decided_on' => $submitted ? $held : null,
            'school_head_name' => $stage === 2 ? 'Erfundene Schulleitung' : null,
            'secondary_teacher_name' => $stage === 2 ? 'Erfundene Sek-Lehrperson' : null,
            'submitted_at' => $submitted ? $this->dateTime(-1) : null,
        ])->save();
    }

    private function appointment(TransitionStudent $student, TransitionClass $class): void
    {
        ConversationAppointment::query()->create([
            'transition_student_id' => $student->id,
            'scheduled_at' => $this->dateTime($this->random->getInt(1, 20), $this->random->getInt(13, 18)),
            'duration_minutes' => 30,
            'place' => 'Schulzimmer '.$class->name,
        ]);
    }

    private function guardians(TransitionStudent $student, string $family): void
    {
        $types = $this->random->getInt(0, 4) === 0 ? ['mother'] : ['mother', 'father'];
        foreach ($types as $position => $type) {
            $given = $type === 'mother'
                ? self::GIVEN_NAMES[$this->random->getInt(0, 19)]
                : self::GIVEN_NAMES[$this->random->getInt(20, count(self::GIVEN_NAMES) - 5)];
            TransitionGuardian::query()->create([
                'transition_student_id' => $student->id,
                'position' => $position + 1,
                'relationship_type' => $type,
                'last_name' => $family,
                'first_name' => $given,
                'email' => self::mailLocal($given, $family).'.'.$this->random->getInt(10, 99).'@eltern.example',
                'mobile_phone' => '+41 00 000 '.sprintf('%02d %02d', $this->random->getInt(10, 99), $this->random->getInt(10, 99)),
            ]);
        }
    }

    /** @return array{0: string, 1: string} Vorname, Nachname; jede Kombination nur einmal */
    private function name(): array
    {
        for ($try = 0; $try < 50; $try++) {
            $given = self::GIVEN_NAMES[$this->random->getInt(0, count(self::GIVEN_NAMES) - 1)];
            $family = self::FAMILY_NAMES[$this->random->getInt(0, count(self::FAMILY_NAMES) - 1)];
            if (! isset($this->used[$given.'|'.$family])) {
                break;
            }
        }
        $this->used[$given.'|'.$family] = 1;

        return [$given, $family];
    }

    /** @param  array<string, int>  $weights  Wert → Gewicht */
    private function pick(array $weights): string
    {
        $roll = $this->random->getInt(1, max(1, array_sum($weights)));
        foreach ($weights as $value => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return (string) $value;
            }
        }

        return (string) array_key_first($weights);
    }

    private function date(int $days): string
    {
        return $this->today->copy()->addDays($days)->toDateString();
    }

    private function dateTime(int $days, int $hour = 10): Carbon
    {
        return $this->today->copy()->addDays($days)->setTime($hour, $this->random->getInt(0, 3) * 15);
    }

    private static function mailLocal(string $given, string $family): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', Str::lower(Str::ascii($given.'.'.$family))), '-');
    }
}
