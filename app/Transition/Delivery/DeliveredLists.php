<?php

namespace App\Transition\Delivery;

use App\Access\AccountRights;
use App\Models\DeliveredStudent;
use App\Models\MunicipalityDelivery;
use App\Models\SendingSchool;
use App\Models\SendingSchoolHead;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Support\CodeNames;
use App\Transition\Lists\StudentTable;
use App\Transition\Manual\ManualEntry;
use App\Transition\Parents\ContactProtection;
use App\Transition\ReadLog;
use App\Transition\RelationshipType;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Str;

/**
 * Listen «Lernende» und «Personal» der Primarschulgemeinde bis zum Abschluss der Lieferung (#1031, DB-Standard RS12). Lernende nur aus dem
 * gelieferten Stand ({@see DeliveredState}): ohne Stand, Hinweise, Zähler oder Verweis auf das Kind. Jeder Abruf steht vorher im Protokoll.
 *
 * @phpstan-import-type Column from StudentTable
 * @phpstan-import-type Row from StudentTable
 */
final class DeliveredLists
{
    private const STUDENTS = [
        'family_name' => ['Name', 'text', true],
        'given_name' => ['Vorname', 'text', true],
        'born_on' => ['Geburtsdatum', 'date', true],
        'gender' => ['Geschlecht', 'text', false],
        'class' => ['Klasse', 'text', true],
        'school' => ['Schulhaus', 'text', true],
        'street_address' => ['Adresse', 'text', true],
        'postal_code' => ['PLZ', 'text', false],
        'locality' => ['Ort', 'text', true],
        'country' => ['Land', 'text', false],
        'phone' => ['Telefon privat', 'text', false],
        'mobile_phone' => ['Telefon mobil', 'text', false],
        'email' => ['E-Mail', 'text', false],
    ];

    private const GUARDIAN = [
        'name' => ['Name', true],
        'relationship' => ['Beziehung', false],
        'mobile_phone' => ['Mobile', true],
        'phone' => ['Telefon privat', false],
        'work_phone' => ['Telefon Geschäft', false],
        'email' => ['E-Mail', false],
        'work_email' => ['E-Mail Geschäft', false],
        'address' => ['Adresse', false],
    ];

    private const MORE = [
        'emergency1_person' => ['Notfall 1: Person', 'text', false],
        'emergency1_phone' => ['Notfall 1: Nummer', 'text', false],
        'emergency2_person' => ['Notfall 2: Person', 'text', false],
        'emergency2_phone' => ['Notfall 2: Nummer', 'text', false],
        'call_name' => ['Rufname', 'text', false],
        'all_given_names' => ['Alle Vornamen', 'text', false],
        'moved_in_on' => ['Zuzug', 'date', false],
        'entry_on' => ['Eintritt', 'date', false],
        'kindergarten_entry_on' => ['Eintritt Kindergarten', 'date', false],
        'previous_school_location' => ['Schulort Vorjahr', 'text', false],
        'external_ref' => ['Externe ID', 'text', false],
    ];

    /** Geschützte Spalten je Gruppe der Freigabe (Auflage 2723) */
    private const SECRET = [
        'ahv' => ['social_security_number' => ['AHV-Nummer', 'text', true]],
        'special' => [
            'isr' => ['ISR', 'text', true],
            'isr_text' => ['ISR: Text der Liste', 'text', true],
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
        ],
        'origins' => [
            'nationality' => ['Nationalität', 'text', true],
            'place_of_origin' => ['Heimatort', 'text', true],
            'origin_country' => ['Herkunftsland', 'text', true],
        ],
        'languages' => [
            'first_language' => ['Erstsprache', 'text', true],
            'colloquial_language' => ['Umgangssprache', 'text', true],
        ],
    ];

    private const STAFF = [
        'family_name' => ['Name', 'text', true],
        'given_name' => ['Vorname', 'text', true],
        'role' => ['Funktion', 'text', true],
        'function_title' => ['Bezeichnung der Funktion', 'text', false],
        'school' => ['Schulhaus', 'text', true],
        'classes' => ['Klassen', 'text', true],
        'email' => ['E-Mail', 'text', true],
        'phone' => ['Telefon', 'text', true],
    ];

    /**
     * @param  'list'|'export'  $context
     * @param  list<string>  $groups  geschützte Gruppen, deren Freigabe und Bestätigung der Aufrufer geprüft hat
     * @return array{columns: list<Column>, rows: list<Row>}
     */
    public static function students(User $user, MunicipalityDelivery $delivery, string $context = 'list', array $groups = []): array
    {
        $rows = self::read($user, $delivery, $context, ['personal', ...$groups], fn (DeliveredStudent $e, bool $protected): array => self::student(DeliveredState::visible($e, $protected))
            + ($groups === [] ? [] : self::secret(DeliveredState::secret($e, $groups, $protected), $groups)));
        usort($rows, fn (array $a, array $b): int => self::key($a) <=> self::key($b));

        return ['columns' => self::describe(self::columns() + self::secretColumns($groups)), 'rows' => $rows];
    }

    /**
     * Nur die geschützten Spalten zur schon geladenen Liste; Freigabe und neue Bestätigung prüft der Aufrufer.
     *
     * @param  non-empty-list<string>  $groups
     * @return array{columns: list<Column>, rows: list<Row>}
     */
    public static function protected(User $user, MunicipalityDelivery $delivery, array $groups): array
    {
        return [
            'columns' => self::describe(self::secretColumns($groups)),
            'rows' => self::read($user, $delivery, 'list', $groups, fn (DeliveredStudent $e, bool $protected): array => self::secret(DeliveredState::secret($e, $groups, $protected), $groups)),
        ];
    }

    /**
     * Zuerst das Protokoll, dann lesen. Die geschützte Spalte lädt nur, wer eine ihrer Gruppen verlangt.
     *
     * @param  'list'|'export'  $context
     * @param  list<string>  $groups
     * @param  callable(DeliveredStudent, bool): Row  $values
     * @return list<Row>
     */
    private static function read(User $user, MunicipalityDelivery $delivery, string $context, array $groups, callable $values): array
    {
        $ids = array_values(DeliveredState::entries($delivery)->pluck('transition_student_id')->all());
        ReadLog::deliveredStudents($ids, $delivery, $user, $context, $groups);
        // Schutz vor den Angaben lesen: «nicht eintretend» löscht den Vermerk und leert dabei die Kopie
        $protected = ContactProtection::among($ids);
        $entries = DeliveredState::entries($delivery)->whereIn('transition_student_id', $ids)
            ->get(['id', 'transition_student_id', 'payload', ...($groups === ['personal'] ? [] : ['protected_payload'])]);

        return array_values($entries->map(fn (DeliveredStudent $e): array => ['id' => $e->id] + $values($e, isset($protected[$e->transition_student_id])))->all());
    }

    /**
     * Eigenes Personal, nur was die Gemeinde auch heute schon auf ihren Seiten sieht (Auflage 2705): Lehrpersonen anderer Gemeinden fehlen,
     * ebenso Zugang, Anmeldung, Notizen und Anzahl Lernende.
     *
     * @param  'list'|'export'  $context
     * @return array{columns: list<Column>, rows: list<Row>}
     */
    public static function staff(User $user, MunicipalityDelivery $delivery, string $context = 'list'): array
    {
        $classes = ManualEntry::classes($delivery)->with('school')->get()->keyBy('id');
        $teachers = ManualEntry::teachers($delivery)->get();
        $assigned = TransitionClassTeacher::query()->whereIn('transition_class_id', $classes->keys())->whereIn('transition_teacher_id', $teachers->pluck('id'))->get()->groupBy('transition_teacher_id');
        $rows = $teachers->map(function (TransitionTeacher $t) use ($classes, $assigned): array {
            $own = $classes->only(($assigned[$t->id] ?? collect())->pluck('transition_class_id')->all());

            return self::person($t->id, [
                'family_name' => $t->family_name, 'given_name' => $t->given_name, 'role' => 'Klassenlehrperson', 'email' => $t->email, 'phone' => $t->phone,
                'school' => $own->map(fn (TransitionClass $c): string => $c->school->name)->unique()->sort()->implode(', '),
                'classes' => $own->pluck('name')->sort(SORT_NATURAL)->implode(', '),
            ]);
        })->values()->all();
        $schools = SendingSchool::query()->where('sending_municipality_id', $delivery->sending_municipality_id)->pluck('name', 'id');
        foreach (SendingSchoolHead::query()->where('transition_round_id', $delivery->transition_round_id)->whereIn('sending_school_id', $schools->keys())->get() as $head) {
            $rows[] = self::person($head->id, ['family_name' => $head->family_name, 'given_name' => $head->given_name, 'role' => 'Schulleitung', 'school' => (string) $schools[$head->sending_school_id], 'email' => $head->email]);
        }
        foreach (AccountRights::primaryOffices()->where('sending_municipality_id', $delivery->sending_municipality_id)->with('primaryProfile')->get() as $account) {
            $profile = $account->primaryProfile;
            $rows[] = self::person($account->id, [
                // ältere Konten ohne Profil: Name als Ganzes
                'family_name' => $profile->family_name ?? $account->name, 'given_name' => $profile?->given_name, 'role' => 'Schulverwaltung',
                'function_title' => $profile?->function_title, 'email' => $account->email, 'phone' => $profile?->phone_direct,
            ]);
        }
        usort($rows, fn (array $a, array $b): int => self::key($a) <=> self::key($b));
        SecurityLog::record('delivery_lists.staff_read', $delivery->organization_id, [
            'delivery_id' => $delivery->id, 'municipality_id' => $delivery->sending_municipality_id, 'round_id' => $delivery->transition_round_id, 'context' => $context, 'count' => count($rows),
        ], actor: new Actor('user', $user->id));

        return ['columns' => self::describe(self::STAFF), 'rows' => $rows];
    }

    /** @return array<string, array{0: string, 1: string, 2: bool}> */
    private static function columns(): array
    {
        $guardians = [];
        foreach ([1, 2] as $position) {
            foreach (self::GUARDIAN as $key => [$label, $main]) {
                $guardians["guardian{$position}_{$key}"] = ["Eltern {$position}: {$label}", 'text', $main && $position === 1];
            }
        }

        return self::STUDENTS + $guardians + self::MORE;
    }

    /**
     * @param  list<string>  $groups
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    private static function secretColumns(array $groups): array
    {
        return array_merge([], ...array_values(array_intersect_key(self::SECRET, array_flip($groups))));
    }

    /**
     * @param  array<string, string|null>  $p
     * @param  list<string>  $groups
     * @return Row
     */
    private static function secret(array $p, array $groups): array
    {
        foreach (['isr', 'no_pork', 'food_allergies'] as $key) {
            $p[$key] = match ($p[$key] ?? null) {
                'yes' => 'Ja', 'no' => 'Nein', default => $p[$key] ?? null,
            };
        }
        $p['nationality'] = CodeNames::country($p['nationality_code'] ?? null) ?? $p['nationality_code_text'] ?? null;
        $p['first_language'] = CodeNames::language($p['first_language_code'] ?? null) ?? $p['first_language_code_text'] ?? null;

        return array_replace(array_map(fn (): ?string => null, self::secretColumns($groups)), array_intersect_key($p, self::secretColumns($groups)));
    }

    /**
     * @param  array<string, string|null>  $p
     * @return Row
     */
    private static function student(array $p): array
    {
        $p['gender'] = match ($p['gender'] ?? null) {
            'male' => 'männlich', 'female' => 'weiblich', 'diverse' => 'divers', default => null,
        };
        foreach ([1, 2] as $n) {
            $p["guardian{$n}_name"] = trim(($p["guardian{$n}_last_name"] ?? '').' '.($p["guardian{$n}_first_name"] ?? '')) ?: null;
            $p["guardian{$n}_relationship"] = RelationshipType::tryFrom($p["guardian{$n}_relationship"] ?? '')?->label();
            $p["guardian{$n}_address"] = implode(', ', array_filter([$p["guardian{$n}_street_address"] ?? '', trim(($p["guardian{$n}_postal_code"] ?? '').' '.($p["guardian{$n}_locality"] ?? ''))])) ?: null;
        }

        return array_map(fn (string $key): ?string => $p[$key] ?? null, array_combine(array_keys(self::columns()), array_keys(self::columns())));
    }

    /**
     * @param  array<string, string|null>  $values
     * @return Row
     */
    private static function person(string $id, array $values): array
    {
        return ['id' => $id] + array_replace(array_fill_keys(array_keys(self::STAFF), null), $values);
    }

    /** @param  Row  $row */
    private static function key(array $row): string
    {
        return Str::lower(Str::ascii($row['family_name'].' '.$row['given_name'])).$row['id'];
    }

    /**
     * @param  array<string, array{0: string, 1: string, 2: bool}>  $columns
     * @return list<Column>
     */
    private static function describe(array $columns): array
    {
        return array_map(fn (string $key, array $c): array => ['key' => $key, 'label' => $c[0], 'type' => $c[1], 'main' => $c[2]], array_keys($columns), array_values($columns));
    }
}
