<?php

namespace App\Transition\Form\Templates;

use App\Models\TransitionRound;
use App\Support\RegistrySettings;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormsV8;
use App\Transition\Form\OverlayPdf;
use App\Transition\MeasureType;
use App\Transition\RoundStatus;
use App\Transition\SchoolModel;
use EduKSX\Core\Settings\Settings;
use InvalidArgumentException;

/**
 * Was auf einem Übertrittsformular stehen kann (#933, U146): genau die Einträge des mitgelieferten Formulars, nie mehr. Ein eigenes
 * Formular kann sie verschieben oder weglassen, aber keine Angabe hinzufügen; so gelten die Rechte je Eintrag unverändert
 * (FormsV8::limit, protect). Neue Ausgaben von EduKSX dürfen dazu die Felder aus AddedFields enthalten (#977). Kennung = Seite im Standard und Schlüssel, z. B. «2.family_name».
 *
 * @phpstan-import-type Field from OverlayPdf
 *
 * @phpstan-type Entry array{key: string, page: int, kind: 'text'|'area'|'box'|'logo', label: string, group: string, required: bool, field: Field}
 */
final class FormCatalog
{
    /** Adresse der Seite → Dokument */
    public const DOCUMENTS = [
        'personaldaten' => DocumentCodes::PERSONAL_DATA,
        'zuteilungsentscheid-1' => DocumentCodes::FIRST_DECISION,
        'zuteilungsentscheid-2' => DocumentCodes::SECOND_DECISION,
        'foerdermassnahmen' => DocumentCodes::SPECIAL_NEEDS,
    ];

    /** @return array<string, string> ohne «Fördermassnahmen», wenn die Schule sie nicht verwendet */
    public static function inUse(): array
    {
        return array_filter(self::DOCUMENTS, fn (string $document): bool => $document !== DocumentCodes::SPECIAL_NEEDS || app(Settings::class)->bool(RegistrySettings::SPECIAL_NEEDS_PAGE));
    }

    /** @var array<string, array{0: string, 1: string}> Dokument → Titel, Zweck */
    public const TITLES = [
        DocumentCodes::PERSONAL_DATA => ['Personaldaten', 'Angaben zum Kind und zu den Eltern'],
        DocumentCodes::FIRST_DECISION => ['Zuteilungsentscheid 1', 'Antrag der Klassenlehrperson und Elterngespräch'],
        DocumentCodes::SECOND_DECISION => ['Zuteilungsentscheid 2', 'Zweitgespräch, wenn keine Einigung besteht'],
        DocumentCodes::SPECIAL_NEEDS => ['Fördermassnahmen', 'Beilage zum Zuteilungsentscheid'],
    ];

    /** Ohne diese Einträge wäre das Blatt niemandem zuzuordnen oder der Entscheid nicht lesbar (Auflage 2336). */
    private const REQUIRED = '/^(family_name|given_name|born_on|birth_year|agreed|disagreed|header_legend)$/';

    private const LABELS = [
        'family_name' => 'Kind: Name', 'given_name' => 'Kind: Vorname', 'call_name' => 'Kind: Rufname', 'all_given_names' => 'Kind: alle Vornamen',
        'salutation' => 'Kind: Anrede', 'title' => 'Kind: Titel', 'gender' => 'Kind: Geschlecht', 'gender_female' => 'Schülerin', 'gender_male' => 'Schüler',
        'born_on' => 'Kind: Geburtsdatum', 'birth_year' => 'Kind: Jahrgang', 'external_ref' => 'Externe ID',
        'nationality' => 'Nationalität', 'origin_country' => 'Herkunftsland', 'place_of_origin' => 'Heimatort', 'first_language' => 'Erstsprache',
        'colloquial_language' => 'Umgangssprache', 'image_use' => 'Bildverwendung', 'street_address' => 'Strasse', 'postal_code' => 'PLZ', 'locality' => 'Ort',
        'address_type' => 'Adressart', 'country' => 'Land', 'moved_in_on' => 'Zuzug am', 'email' => 'E-Mail', 'phone' => 'Telefon', 'mobile_phone' => 'Mobiltelefon',
        'municipality' => 'Schulgemeinde', 'school' => 'Schulhaus', 'school_year' => 'Schuljahr', 'class' => 'Klasse', 'division' => 'Abteilung', 'curriculum' => 'Lehrplan',
        'curriculum_status' => 'Lehrplanstatus', 'bista_school_type' => 'Schulart (Bista)', 'external_school' => 'Externe Schule', 'previous_school_location' => 'Vorheriger Schulort',
        'entry_on' => 'Eintritt am', 'kindergarten_entry_on' => 'Eintritt Kindergarten', 'teacher_family_name' => 'Lehrperson: Name', 'teacher_given_name' => 'Lehrperson: Vorname',
        'teacher_phone' => 'Lehrperson: Telefon', 'teacher_email' => 'Lehrperson: E-Mail', 'emergency1_person' => 'Notfallkontakt 1: Person', 'emergency1_phone' => 'Notfallkontakt 1: Telefon',
        'emergency2_person' => 'Notfallkontakt 2: Person', 'emergency2_phone' => 'Notfallkontakt 2: Telefon', 'placement_requests_due' => 'Frist für Gesuche',
        'remarks' => 'Bemerkungen zum Antrag', 'gymnasium' => 'Gymnasium', 'private_school' => 'Privatschule', 'sport_school' => 'Sportschule', 'has_attachments' => 'Weitere Beilagen',
        'decided_place_date' => 'Ort und Datum (Antrag)', 'conversation_on' => 'Gesprächsdatum', 'conversation_remark' => 'Bemerkungen zum Gespräch',
        'conversation_place_date' => 'Ort und Datum (Gespräch)', 'agreed' => 'Einverstanden', 'disagreed' => 'Nicht einverstanden', 'second_guardian_present' => 'Zweite Person anwesend',
        'second_guardian_absent' => 'Zweite Person nicht anwesend', 'parents_place_date' => 'Ort und Datum (Eltern)', 'parents_remarks' => 'Bemerkungen der Eltern',
        'school_head_name' => 'Schulleitung: Name', 'secondary_teacher_name' => 'Lehrperson Sekundarschule: Name', 'measures_note' => 'Hinweise zu den Massnahmen',
        'disadvantage_compensation' => 'Nachteilsausgleich', 'disadvantage_compensation_note' => 'Nachteilsausgleich: Massnahmen', 'special_attention_note' => 'Beim Übertritt beachten',
        'teacher_place_date' => 'Ort und Datum (Lehrperson)', 'completeness_place_date' => 'Ort und Datum (Vollständigkeit)', 'records_access_place_date' => 'Ort und Datum (Abklärungsakten)',
        'header_logo' => 'Logo der Schule', 'header_name' => 'Name der Schule (ohne Logo)', 'header_legend' => 'Lesehilfe', 'header_address' => 'Adresse der Schule', 'header_contact' => 'Kontakt der Schule',
        'header_requests' => 'Hinweis zu Gesuchen', 'header_special_needs_note' => 'Hinweis zu den Angaben',
    ];

    private const GUARDIAN = [
        'last_name' => 'Name', 'first_name' => 'Vorname', 'relationship' => 'Beziehung', 'all_given_names' => 'alle Vornamen', 'call_name' => 'Rufname', 'salutation' => 'Anrede',
        'title' => 'Titel', 'born_on' => 'Geburtsdatum', 'gender' => 'Geschlecht', 'address_type' => 'Adressart', 'care_of' => 'c/o', 'street_address' => 'Strasse', 'postal_code' => 'PLZ',
        'locality' => 'Ort', 'country' => 'Land', 'mobile_phone' => 'Mobiltelefon', 'phone' => 'Telefon', 'work_phone' => 'Telefon Arbeit', 'email' => 'E-Mail', 'work_email' => 'E-Mail Arbeit',
        'custody_yes' => 'Sorgerecht ja', 'custody_no' => 'Sorgerecht nein', 'correspondence_yes' => 'Korrespondenz ja', 'correspondence_no' => 'Korrespondenz nein',
    ];

    private const MEASURE = ['since' => 'seit', 'person' => 'Fachperson', 'continue' => 'weiterführen', 'suspend' => 'aussetzen', 'complete' => 'abschliessen'];

    private const SUBJECTS = ['mathematics' => 'Mathematik', 'german' => 'Deutsch', 'french' => 'Französisch', 'english' => 'Englisch'];

    /**
     * Einträge beider Seiten, in der Reihenfolge des Standards.
     *
     * @param  bool  $required  ohne: spart beim Ausfüllen die Abfrage, was die Schule führt
     * @return array<string, Entry>
     */
    public static function entries(string $document, bool $required = true): array
    {
        $entries = [];
        $offered = $required ? self::offered() : [];
        foreach (FormsV8::layouts($document) as $layout) {
            foreach ($layout['fields'] as $key => $field) {
                if ($key === 'social_security_number') {
                    continue;   // steht nie auf dem Blatt (Auflage 2193), darum auch nicht zum Platzieren
                }
                $entries[$layout['page'].'.'.$key] = [
                    'key' => $key,
                    'page' => $layout['page'],
                    'kind' => match ($field['type']) {
                        'text', 'area', 'box', 'logo' => $field['type'],
                        default => throw new InvalidArgumentException("Feldart {$field['type']} ist nicht vorgesehen."),
                    },
                    'label' => self::label($key),
                    'group' => self::group($key),
                    'required' => preg_match(self::REQUIRED, $key) === 1 || in_array($key, $offered, true),
                    'field' => $field,
                ];
            }
        }

        return $entries;
    }

    /**
     * Dazu die Felder neuer Ausgaben, die es im V8 nicht gibt (#977). Sie fehlen auf jedem Formular, das sie nicht platziert, ohne Hinweis.
     *
     * @return array<string, Entry>
     */
    public static function all(string $document, bool $required = true): array
    {
        $entries = self::entries($document, $required);
        foreach (AddedFields::of($document) as $key => $field) {
            $entries[$field['page'].'.'.$key] = [
                'key' => $key, 'page' => $field['page'], 'kind' => $field['type'], 'label' => $field['label'], 'group' => $field['group'], 'required' => false,
                'field' => ['x' => 0, 'y' => 0] + array_intersect_key($field, array_flip(['type', 'size', 'align', 'style', 'dash'])),
            ];
        }

        return $entries;
    }

    public static function label(string $key): string
    {
        if (isset(self::LABELS[$key])) {
            return self::LABELS[$key];
        }
        if (preg_match('/^guardian_([12])_(\w+)$/', $key, $m) === 1 && isset(self::GUARDIAN[$m[2]])) {
            return "Person {$m[1]}: ".self::GUARDIAN[$m[2]];
        }
        if (preg_match('/^level_([a-z]+)_(i{1,3})$/', $key, $m) === 1) {
            return self::SUBJECTS[$m[1]].' '.strtoupper($m[2]);
        }
        if (preg_match('/^division_([abc])$/', $key, $m) === 1) {
            return 'Abteilung '.strtoupper($m[1]);
        }
        foreach (MeasureType::cases() as $type) {
            if ($key === $type->value) {
                return $type->label();
            }
            if (str_starts_with($key, $type->value.'_') && isset(self::MEASURE[$suffix = substr($key, strlen($type->value) + 1)])) {
                return $type->label().': '.self::MEASURE[$suffix];
            }
        }

        throw new InvalidArgumentException("Eintrag {$key} hat keine Bezeichnung.");
    }

    private static function group(string $key): string
    {
        return match (true) {
            str_starts_with($key, 'header_') => 'Kopf und Fuss',
            preg_match('/^(guardian_|second_guardian|emergency|parents_|agreed|disagreed|completeness|records)/', $key) === 1 => 'Eltern',
            preg_match('/^(municipality|school$|school_year|class$|teacher_|school_head|secondary_teacher|division$|curriculum|bista|external_school|previous_school|entry_on|kindergarten|placement_requests)/', $key) === 1 => 'Schule',
            preg_match('/^(division_|level_|remarks|decided|conversation|gymnasium|private_school|sport_school|has_attachments)/', $key) === 1 => 'Zuteilung',
            self::measure($key) => 'Massnahmen',
            default => 'Kind',
        };
    }

    private static function measure(string $key): bool
    {
        if (preg_match('/^(measures_note|disadvantage|special_attention)/', $key) === 1) {
            return true;
        }
        foreach (MeasureType::cases() as $type) {
            if (str_starts_with($key, $type->value)) {
                return true;
            }
        }

        return false;
    }

    /** Kästchen einer Abteilung oder Anforderungsstufe? */
    public static function decides(string $key): bool
    {
        return preg_match('/^(division_[abc]|level_\w+_i{1,3})$/', $key) === 1;
    }

    /** @return list<string> Kästchen der Abteilungen und Stufen, welche die Schule heute oder in einer laufenden Einschulung führt; ohne sie wäre ein Entscheid unvollständig */
    private static function offered(): array
    {
        $keys = [];
        $models = TransitionRound::query()->where('status', '!=', RoundStatus::Closed->value)->where('form_version', TransitionRound::FORMS_V8)->get()->map(SchoolModel::fromRound(...));
        foreach ([SchoolModel::fromSettings(), ...$models] as $model) {
            array_push($keys, ...array_map(fn (string $division): string => 'division_'.strtolower($division), $model->divisionValues()));
            foreach ($model->subjectValues() as $subject) {
                foreach ($model->levelValues() as $level) {
                    $keys[] = 'level_'.$subject.'_'.strtolower($level);
                }
            }
        }

        return array_values(array_unique($keys));
    }
}
