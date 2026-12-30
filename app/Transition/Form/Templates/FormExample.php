<?php

namespace App\Transition\Form\Templates;

/** Erfundene Angaben für die Vorschau der Übertrittsformulare (#933); nie Angaben eines Kindes. */
final class FormExample
{
    /** Zeigt nur den Platz: kein gültiger Dokumentcode (Prüfzeichen falsch), der Scan nimmt ihn nicht an. */
    public const CODE = '000000000001';

    private const VALUES = [
        'family_name' => 'Muster', 'given_name' => 'Lina', 'call_name' => 'Lina', 'all_given_names' => 'Lina Maria', 'salutation' => 'Frau', 'gender' => 'weiblich',
        'born_on' => '14.05.2014', 'birth_year' => '2014', 'external_ref' => 'M-1001', 'nationality' => 'Schweiz', 'origin_country' => 'Schweiz', 'place_of_origin' => 'Musterhausen',
        'first_language' => 'Deutsch', 'colloquial_language' => 'Deutsch', 'image_use' => 'erlaubt', 'street_address' => 'Musterweg 1', 'postal_code' => '8888', 'locality' => 'Musterhausen',
        'address_type' => 'Hauptwohnsitz', 'country' => 'Schweiz', 'moved_in_on' => '01.08.2018', 'phone' => '044 555 01 00', 'municipality' => 'Musterhausen', 'school' => 'Schulhaus Muster',
        'school_year' => '2026/27', 'class' => '6b', 'curriculum' => 'Regelklasse', 'teacher_family_name' => 'Muster', 'teacher_given_name' => 'Nora', 'teacher_phone' => '044 555 01 01',
        'teacher_email' => 'nora.muster@schule.example', 'emergency1_person' => 'Eva Muster', 'emergency1_phone' => '079 555 01 02', 'placement_requests_due' => '30.04.2027',
        'gender_female' => true, 'division_a' => true, 'level_mathematics_i' => true, 'level_german_i' => true, 'level_french_ii' => true, 'level_english_i' => true,
        'remarks' => 'Lina arbeitet selbständig und sorgfältig.', 'decided_place_date' => 'Musterhausen, 12.02.2027', 'conversation_on' => '12.02.2027',
        'conversation_remark' => 'Die Eltern sind mit dem Vorschlag einverstanden.', 'conversation_place_date' => 'Musterhausen, 12.02.2027', 'agreed' => true, 'second_guardian_present' => true,
        'parents_place_date' => 'Musterhausen, 12.02.2027', 'school_head_name' => 'Rita Muster', 'secondary_teacher_name' => 'Paul Muster',
        'speech_therapy' => true, 'speech_therapy_since' => '2024', 'speech_therapy_person' => 'Anna Muster', 'speech_therapy_continue' => true,
        'if_german' => true, 'if_german_since' => '2025', 'if_german_person' => 'Beat Muster', 'if_german_complete' => true, 'measures_note' => 'Beispieltext zu den Massnahmen.',
        'disadvantage_compensation' => true, 'disadvantage_compensation_note' => 'Beispieltext: mehr Zeit bei Prüfungen.', 'special_attention_note' => 'Beispieltext: Sitzplatz vorne.',
        'teacher_place_date' => 'Musterhausen, 12.02.2027', 'completeness_place_date' => 'Musterhausen, 12.02.2027', 'records_access_place_date' => 'Musterhausen, 12.02.2027',
    ];

    private const GUARDIAN = [
        'last_name' => 'Muster', 'born_on' => '03.03.1984', 'address_type' => 'Hauptwohnsitz', 'street_address' => 'Musterweg 1', 'postal_code' => '8888', 'locality' => 'Musterhausen',
        'country' => 'Schweiz', 'phone' => '044 555 01 00', 'custody_yes' => true, 'correspondence_yes' => true,
    ];

    /** @return array<string, string|bool|null> jeder Eintrag des Dokuments; ohne Beispiel erscheint «-» wie bei nicht erfassten Angaben */
    public static function values(string $document): array
    {
        $values = self::VALUES;
        foreach ([1 => ['Eva', 'Mutter', 'weiblich', 'Frau', '079 555 01 02'], 2 => ['Jonas', 'Vater', 'männlich', 'Herr', '079 555 01 03']] as $position => [$name, $relationship, $gender, $salutation, $mobile]) {
            $guardian = ['first_name' => $name, 'all_given_names' => $name, 'relationship' => $relationship, 'gender' => $gender, 'salutation' => $salutation, 'mobile_phone' => $mobile, 'email' => strtolower($name).'.muster@post.example'] + self::GUARDIAN;
            foreach ($guardian as $key => $value) {
                $values["guardian_{$position}_{$key}"] = $value;
            }
        }
        $result = [];
        foreach (FormCatalog::entries($document) as $entry) {
            if ($entry['group'] !== 'Kopf und Fuss') {
                $result[$entry['key']] = $values[$entry['key']] ?? null;
            }
        }
        foreach (AddedFields::of($document) as $key => $field) {
            $result[$key] = $field['example'] ?? $values[$key] ?? null;
        }

        return $result;
    }
}
