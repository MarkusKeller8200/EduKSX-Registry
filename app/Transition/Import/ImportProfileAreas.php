<?php

namespace App\Transition\Import;

/**
 * Aufbau der Seite «Importprofil» (#998, AD115): sieben Bereiche mit Untergruppen über den Feldern von `ImportFields`. Ein
 * neues Feld gehört in eine Untergruppe; fehlt es, steht es unter «Weitere Angaben» seines Bereichs, statt zu verschwinden.
 */
final class ImportProfileAreas
{
    /** @var array<string, array{label: string, groups: array<string, list<string>>}> Feldgruppe → Bereich */
    private const AREAS = [
        'student' => ['label' => 'Lernende', 'groups' => [
            'Personalien' => ['family_name', 'given_name', 'born_on', 'external_ref', 'social_security_number', 'gender'],
            'Weitere Personalien' => ['call_name', 'all_given_names', 'salutation', 'title'],
            'Kontakt und Adresse' => ['email', 'mobile_phone', 'phone', 'street_address', 'postal_code', 'locality', 'country', 'address_type', 'moved_in_on'],
            'Herkunft und Sprachen' => ['nationality_code', 'place_of_origin', 'origin_country', 'first_language_code', 'colloquial_language'],
            'Bildverwendung' => ['image_use'],
        ]],
        'school' => ['label' => 'Schule und Klasse', 'groups' => [
            'Schulhaus und Klasse' => ['school', 'class', 'teacher_text', 'division', 'curriculum', 'curriculum_status'],
            'Eintritt und frühere Schule' => ['entry_on', 'kindergarten_entry_on', 'previous_school_location', 'external_school', 'bista_school_type'],
        ]],
        'emergency' => ['label' => 'Notfallkontakte', 'groups' => [
            'Notfallkontakt 1' => ['emergency1_person', 'emergency1_phone'],
            'Notfallkontakt 2' => ['emergency2_person', 'emergency2_phone'],
        ]],
        'special' => ['label' => 'Besondere Angaben', 'groups' => [
            'Sonderschulung' => ['isr'],
            'Gesundheit' => ['complaints', 'allergies', 'medication'],
            'Ernährung' => ['diet', 'no_pork', 'food_allergies', 'diet_remarks'],
            'Konfession und Bemerkungen' => ['religion', 'remarks'],
        ]],
        'guardian1' => ['label' => 'Erziehungsberechtigte Person 1', 'groups' => self::GUARDIAN],
        'guardian2' => ['label' => 'Erziehungsberechtigte Person 2', 'groups' => self::GUARDIAN],
        'teacher' => ['label' => 'Klassenlehrperson', 'groups' => [
            'Name und Kontakt' => ['teacher_family_name', 'teacher_given_name', 'teacher_phone', 'teacher_email'],
        ]],
    ];

    /** Untergruppen je erziehungsberechtigter Person, Felder ohne Präfix */
    private const GUARDIAN = [
        'Personalien' => ['last_name', 'first_name', 'relationship', 'gender', 'born_on'],
        'Weitere Personalien' => ['call_name', 'all_given_names', 'salutation', 'title'],
        'Kontakt und Adresse' => ['email', 'mobile_phone', 'phone', 'work_phone', 'work_email', 'care_of', 'street_address', 'postal_code', 'locality', 'address_type'],
        'Berechtigungen' => ['custody', 'correspondence'],
    ];

    /**
     * @param  array<string, string>  $profile  Zielfeld → Spaltenname
     * @return list<array{key: string, label: string, restricted: bool, groups: list<array{label: string, fields: list<array{key: string, label: string, column: string, recognized: bool}>}>}>
     */
    public static function build(array $profile): array
    {
        $recognized = array_flip(self::recognized($profile));
        $areas = [];
        foreach (self::AREAS as $area => ['label' => $label, 'groups' => $named]) {
            $open = array_keys(array_filter(ImportFields::all(), fn (array $field): bool => $field['group'] === $area));
            $prefix = in_array($area, ['guardian1', 'guardian2'], true) ? $area.'_' : '';
            $groups = [];
            foreach ($named as $title => $names) {
                $keys = array_values(array_intersect(array_map(fn (string $name): string => $prefix.$name, $names), $open));
                $open = array_diff($open, $keys);
                $groups[$title] = $keys;
            }
            $groups['Weitere Angaben'] = array_values($open);

            $areas[] = [
                'key' => $area,
                'label' => $label,
                'restricted' => $area === 'special',
                'groups' => array_values(array_map(fn (string $title, array $keys): array => [
                    'label' => $title,
                    'fields' => array_map(fn (string $key): array => [
                        'key' => $key,
                        'label' => ImportFields::all()[$key]['label'],
                        'column' => $profile[$key] ?? '',
                        'recognized' => isset($recognized[$key]),
                    ], $keys),
                ], array_keys(array_filter($groups)), array_filter($groups))),
            ];
        }

        return $areas;
    }

    /**
     * Felder, deren Spaltennamen der Import auch ohne Profil sicher demselben Feld zuordnet. Nur berechnet: Das Profil
     * speichert weiterhin nichts ausser Spaltennamen (Auflage 97).
     *
     * @param  array<string, string>  $profile
     * @return list<string>
     */
    private static function recognized(array $profile): array
    {
        $headers = array_values(array_unique($profile));
        ['map' => $map, 'uncertain' => $uncertain] = ImportFields::suggestWithCertainty($headers, null);

        return array_values(array_filter(array_keys($profile), fn (string $key): bool => ($map[$key] ?? null) !== null
            && $headers[$map[$key]] === $profile[$key] && ! in_array($key, $uncertain, true)));
    }
}
