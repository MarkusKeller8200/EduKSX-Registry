<?php

namespace App\Transition\Lists;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Models\SendingMunicipality;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\CodeNames;
use App\Transition\Handover\HandoverConsent;
use App\Transition\Parents\ImageConsent;
use App\Transition\ReadLog;
use App\Transition\SocialSecurityNumbers;
use App\Transition\StudentView;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Lernende einer Schulgemeinde in einer Einschulung als Tabelle (#1029, U187, Auflagen 2630 ff.). Feste Zuordnung je Spalte, nie alle
 * Schlüssel der Details. Einzige Stelle für Anzeige und Excel-Datei; jeder Aufruf steht zuerst im Leseprotokoll. Nie: Rückseite (K4),
 * Zuteilung, Abteilung, Elternerklärung.
 *
 * @phpstan-type Column array{key: string, label: string, type: string, main: bool}
 * @phpstan-type Row array<string, string|int|null>
 */
final class StudentTable
{
    /** Schlüssel → Bezeichnung, Typ, in der Vorgabe sichtbar */
    private const COLUMNS = [
        'family_name' => ['Name', 'text', true],
        'given_name' => ['Vorname', 'text', true],
        'born_on' => ['Geburtsdatum', 'date', true],
        'gender' => ['Geschlecht', 'text', false],
        'status' => ['Stand', 'text', true],
        'class' => ['Klasse', 'text', true],
        'school' => ['Schulhaus', 'text', true],
        'teacher' => ['Klassenlehrperson', 'text', true],
        'street_address' => ['Adresse', 'text', false],
        'postal_code' => ['PLZ', 'text', false],
        'locality' => ['Ort', 'text', true],
        'country' => ['Land', 'text', false],
        'phone' => ['Telefon privat', 'text', false],
        'mobile_phone' => ['Telefon mobil', 'text', false],
        'email' => ['E-Mail', 'text', false],
        'contact_protected' => ['Kontaktschutz', 'text', true],
        'guardian1_name' => ['Eltern 1: Name', 'text', true],
        'guardian1_relationship' => ['Eltern 1: Beziehung', 'text', false],
        'guardian1_authority' => ['Eltern 1: erziehungsberechtigt', 'text', false],
        'guardian1_mobile_phone' => ['Eltern 1: Mobile', 'text', true],
        'guardian1_phone' => ['Eltern 1: Telefon privat', 'text', false],
        'guardian1_work_phone' => ['Eltern 1: Telefon Geschäft', 'text', false],
        'guardian1_email' => ['Eltern 1: E-Mail', 'text', false],
        'guardian1_work_email' => ['Eltern 1: E-Mail Geschäft', 'text', false],
        'guardian1_address' => ['Eltern 1: Adresse', 'text', false],
        'guardian2_name' => ['Eltern 2: Name', 'text', false],
        'guardian2_relationship' => ['Eltern 2: Beziehung', 'text', false],
        'guardian2_authority' => ['Eltern 2: erziehungsberechtigt', 'text', false],
        'guardian2_mobile_phone' => ['Eltern 2: Mobile', 'text', false],
        'guardian2_phone' => ['Eltern 2: Telefon privat', 'text', false],
        'guardian2_work_phone' => ['Eltern 2: Telefon Geschäft', 'text', false],
        'guardian2_email' => ['Eltern 2: E-Mail', 'text', false],
        'guardian2_work_email' => ['Eltern 2: E-Mail Geschäft', 'text', false],
        'guardian2_address' => ['Eltern 2: Adresse', 'text', false],
        'emergency1_person' => ['Notfall 1: Person', 'text', false],
        'emergency1_phone' => ['Notfall 1: Nummer', 'text', false],
        'emergency2_person' => ['Notfall 2: Person', 'text', false],
        'emergency2_phone' => ['Notfall 2: Nummer', 'text', false],
        'nationality' => ['Nationalität', 'text', false],
        'place_of_origin' => ['Heimatort', 'text', false],
        'origin_country' => ['Herkunftsland', 'text', false],
        'first_language' => ['Erstsprache', 'text', false],
        'colloquial_language' => ['Umgangssprache', 'text', false],
        'call_name' => ['Rufname', 'text', false],
        'all_given_names' => ['Alle Vornamen', 'text', false],
        'moved_in_on' => ['Zuzug', 'date', false],
        'entry_on' => ['Eintritt', 'date', false],
        'kindergarten_entry_on' => ['Eintritt Kindergarten', 'date', false],
        'previous_school_location' => ['Schulort Vorjahr', 'text', false],
        'image_use' => ['Bildverwendung', 'text', false],
        'external_ref' => ['Externe ID', 'text', false],
        'missing' => ['Fehlende Angaben', 'number', true],
    ];

    /**
     * Besonders schützenswerte Angaben: erst nach einer neuen Bestätigung (K3, K5). Lehrplan, externe Schule und Schulart gehören dazu,
     * weil sie auf Förderung oder Sonderschulung schliessen lassen (2213, 2231, 2633).
     */
    private const PROTECTED = [
        'social_security_number' => ['AHV-Nummer', 'text', true],
        'isr' => ['ISR', 'text', true],
        'isr_text' => ['ISR: Text der Gemeindeliste', 'text', true],
        'curriculum' => ['Klassenlehrplan', 'text', true],
        'curriculum_status' => ['Lehrplanstatus', 'text', true],
        'external_school' => ['Externe Schule', 'text', true],
        'bista_school_type' => ['BISTA-Code Schulart', 'text', true],
        'religion' => ['Konfession', 'text', true],
        'complaints' => ['Beschwerden', 'text', true],
        'allergies' => ['Allergien', 'text', true],
        'medication' => ['Medikamente', 'text', true],
        'diet' => ['Ernährungsform', 'text', true],
        'no_pork' => ['Schweinefleisch-Verzicht', 'text', true],
        'food_allergies' => ['Lebensmittel-Allergien', 'text', true],
        'diet_remarks' => ['Bemerkungen Ernährung', 'text', true],
        'remarks' => ['Bemerkungen', 'text', true],
    ];

    /** Spalten mit erhöhtem Schutz (RS7): Recht → Spalten; ohne das Recht fehlen sie ganz */
    private const ELEVATED = [
        'student_origins.read_protected' => ['nationality', 'place_of_origin', 'origin_country'],
        'student_languages.read_protected' => ['first_language', 'colloquial_language'],
    ];

    /** Kontaktangaben, die ein Kontaktschutz verdeckt (Auflage 2520) */
    private const CONTACT = '/^(street_address|postal_code|locality|country|phone|mobile_phone|email|emergency.*|guardian[12]_(mobile_phone|phone|work_phone|email|work_email|address))$/';

    /** @return array{columns: list<Column>, rows: list<Row>} */
    public static function read(User $user, SendingMunicipality $municipality, TransitionRound $round, string $context, bool $mainOnly = false): array
    {
        $students = self::students($user, $municipality, $round);
        $ids = array_values($students->pluck('id')->all());
        $columns = self::COLUMNS;
        $groups = ['personal'];
        foreach (self::ELEVATED as $ability => $keys) {
            $wanted = ! $mainOnly && ($ids === [] ? AccountRights::has($user, $ability) : AccountRights::grantedOrFail($user, $ability, $ids));
            if ($wanted) {
                $groups[] = Str::before($ability, '.');
            } else {
                $columns = array_diff_key($columns, array_flip($keys));
            }
        }
        if ($mainOnly) {
            $columns = array_filter($columns, fn (array $c): bool => $c[2]);
        }
        ReadLog::municipalityStudents($context, $ids, $round->id, $municipality->id, $groups);
        $teachers = self::teachers($students);

        return ['columns' => self::describe($columns), 'rows' => array_values($students->map(fn (TransitionStudent $s): array => ['id' => $s->id]
            + array_intersect_key(self::values($user, $s, $teachers[$s->transition_class_id] ?? ''), $columns))->all())];
    }

    /**
     * Besondere Angaben, AHV-Nummer nur in der Anzeige und nur mit eigenem Recht (#1081, Auflage 2750); der Aufrufer prüft das Recht auf
     * besondere Angaben und die neue Bestätigung. In der Datei steht die AHV-Nummer nie.
     *
     * @return array{columns: list<Column>, rows: list<Row>}
     */
    public static function readProtected(User $user, SendingMunicipality $municipality, TransitionRound $round, string $context): array
    {
        $students = self::students($user, $municipality, $round);
        $ids = array_values($students->pluck('id')->all());
        $number = $context === 'list' && SocialSecurityNumbers::enabled() && AccountRights::granted($user, 'student_lists.read_ahv_sensitive');
        if ($number) {
            ReadLog::socialSecurityNumbers($context, $ids, $round->id, $municipality->id);
        }
        ReadLog::specialDetails($context, $ids, $round->id, $municipality->id);
        $columns = $number ? self::PROTECTED : array_diff_key(self::PROTECTED, ['social_security_number' => true]);

        return ['columns' => self::describe($columns), 'rows' => array_values($students->map(function (TransitionStudent $s) use ($number): array {
            $k5 = HandoverConsent::limit($s, 'transition_student_details.special', $s->details->special ?? []);
            $schooling = HandoverConsent::limit($s, 'transition_student_details.schooling', $s->details->schooling ?? []);

            return [
                'id' => $s->id,
                ...($number ? ['social_security_number' => $s->social_security_number] : []),
                'isr' => HandoverConsent::allows($s) ? self::yesNo($s->details?->isr) : null,
                'isr_text' => $k5['isr_text'] ?? null,
                'curriculum' => $schooling['curriculum'] ?? null,
                'curriculum_status' => $schooling['curriculum_status'] ?? null,
                'external_school' => $schooling['external_school'] ?? null,
                'bista_school_type' => $schooling['bista_school_type'] ?? null,
                'religion' => $k5['religion'] ?? null,
                'complaints' => $k5['complaints'] ?? null,
                'allergies' => $k5['allergies'] ?? null,
                'medication' => $k5['medication'] ?? null,
                'diet' => $k5['diet'] ?? null,
                'no_pork' => self::yesNo($k5['no_pork'] ?? null),
                'food_allergies' => self::yesNo($k5['food_allergies'] ?? null),
                'diet_remarks' => $k5['diet_remarks'] ?? null,
                'remarks' => $k5['remarks'] ?? null,
            ];
        })->all())];
    }

    /** @return Collection<int, TransitionStudent> */
    private static function students(User $user, SendingMunicipality $municipality, TransitionRound $round): Collection
    {
        return HouseScope::sight($user, 'transition_students.read_personal')->students(TransitionStudent::query()
            ->where('transition_students.transition_round_id', $round->id)->where('transition_students.sending_municipality_id', $municipality->id))
            ->with(['transitionClass.school', 'details', 'guardians', 'form'])->get()
            ->sortBy(fn (TransitionStudent $s): string => Str::lower(Str::ascii($s->family_name.' '.$s->given_name)).$s->id)->values();
    }

    /** @return Row */
    private static function values(User $user, TransitionStudent $student, string $teacher): array
    {
        $personal = HandoverConsent::limit($student, 'transition_student_details.personal', $student->details->personal ?? []);
        $schooling = HandoverConsent::limit($student, 'transition_student_details.schooling', $student->details->schooling ?? []);
        $values = [
            'family_name' => $student->family_name,
            'given_name' => $student->given_name,
            'born_on' => $student->born_on->toDateString(),
            'gender' => match ($student->details?->gender) {
                'male' => 'männlich', 'female' => 'weiblich', 'diverse' => 'divers', default => null,
            },
            // Stand ohne Grund; ihre übrigen Angaben sind gelöscht
            'status' => $student->not_entering_at !== null ? 'tritt nicht ein' : null,
            'class' => $student->transition_class_id === null ? null : $student->className(),
            'school' => $student->transitionClass?->school->name,
            'teacher' => $teacher,
            'street_address' => $student->street_address,
            'postal_code' => $student->postal_code,
            'locality' => $student->locality,
            'phone' => $student->phone,
            'contact_protected' => self::contactNote($student),
            'nationality' => CodeNames::country($student->nationality_code) ?? $personal['nationality_text'] ?? null,
            'first_language' => CodeNames::language($student->first_language_code) ?? $personal['first_language_text'] ?? null,
            // Antworten im Elternzugang gehen der Angabe der Gemeinde vor (#878)
            'image_use' => ImageConsent::text($student) ?? $personal['image_use'] ?? null,
            'external_ref' => $student->external_ref,
            'missing' => count(HandoverConsent::visibleMissing($student, SocialSecurityNumbers::missing($student))),
        ];
        foreach (['country', 'mobile_phone', 'email', 'emergency1_person', 'emergency1_phone', 'emergency2_person', 'emergency2_phone', 'place_of_origin', 'origin_country', 'colloquial_language', 'call_name', 'all_given_names', 'moved_in_on'] as $key) {
            $values[$key] = $personal[$key] ?? null;
        }
        foreach (['entry_on', 'kindergarten_entry_on', 'previous_school_location'] as $key) {
            $values[$key] = $schooling[$key] ?? null;
        }
        foreach ([1, 2] as $position) {
            $guardian = $student->guardians->firstWhere('position', $position);
            foreach ($guardian instanceof TransitionGuardian ? self::guardian($guardian) : [] as $key => $value) {
                $values['guardian'.$position.'_'.$key] = $value;
            }
        }
        if (StudentView::contactsHidden($user, $student)) {
            foreach (array_keys($values) as $key) {
                $values[$key] = preg_match(self::CONTACT, $key) === 1 ? null : $values[$key];
            }
        }

        // in der Reihenfolge der Spalten, ohne Lücken
        return array_replace(array_fill_keys(array_keys(self::COLUMNS), null), $values);
    }

    /** Kontaktschutz und «keine Zustellung» je Elternteil (1235, 2637), ohne Grund; steht in jeder Ausgabe */
    private static function contactNote(TransitionStudent $student): ?string
    {
        $notes = $student->guardians->sortBy('position')->filter(fn (TransitionGuardian $g): bool => $g->no_delivery_at !== null)
            ->map(fn (TransitionGuardian $g): string => "keine Zustellung an Eltern {$g->position}")->values()->all();

        return implode(', ', [...($student->contact_protected_at !== null ? ['geschützt'] : []), ...$notes]) ?: null;
    }

    /** @return Row */
    private static function guardian(TransitionGuardian $guardian): array
    {
        $details = $guardian->details ?? [];
        $address = trim(implode(', ', array_filter([
            $details['street_address'] ?? '', trim(($details['postal_code'] ?? '').' '.($details['locality'] ?? '')),
        ])));

        return [
            'name' => trim($guardian->last_name.' '.$guardian->first_name),
            'relationship' => $guardian->relationship_type->label(),
            'authority' => $guardian->authority->label(),
            'mobile_phone' => $guardian->mobile_phone,
            'phone' => $details['phone'] ?? null,
            'work_phone' => $details['work_phone'] ?? null,
            'email' => $guardian->email,
            'work_email' => $details['work_email'] ?? null,
            'address' => $address !== '' ? $address : null,
        ];
    }

    /**
     * @param  Collection<int, TransitionStudent>  $students
     * @return array<string, string> Klasse → Namen der Klassenlehrpersonen
     */
    private static function teachers(Collection $students): array
    {
        return TransitionClassTeacher::query()->whereIn('transition_class_id', $students->pluck('transition_class_id')->filter()->unique())->with('teacher')->get()
            ->groupBy('transition_class_id')->map(fn ($rows): string => $rows->map(fn (TransitionClassTeacher $r): string => $r->teacher->family_name.' '.$r->teacher->given_name)->sort()->implode(', '))->all();
    }

    /**
     * @param  array<string, array{0: string, 1: string, 2: bool}>  $columns
     * @return list<Column>
     */
    private static function describe(array $columns): array
    {
        return array_map(fn (string $key, array $c): array => ['key' => $key, 'label' => $c[0], 'type' => $c[1], 'main' => $c[2]], array_keys($columns), array_values($columns));
    }

    private static function yesNo(?string $value): ?string
    {
        return match ($value) {
            'yes' => 'Ja', 'no' => 'Nein', default => null,
        };
    }
}
