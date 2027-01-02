<?php

namespace App\Transition\Handover;

use LogicException;

/**
 * Was die neue Schule beim Übertritt ohne Einwilligung erhält (#1081, EduKSX-Architektur KONZEPT-IDENT UT13). Jede fachliche Angabe steht in
 * genau einer der beiden Listen; eine unbekannte gilt als gesperrt. HandoverFieldsTest verlangt für jede neue Spalte einen Eintrag.
 *
 * Fördermassnahmen stehen vorläufig ganz in WITH_CONSENT: Welche notwendig sind, genehmigt die zuständige Stelle der Schule (UT13).
 *
 * Die AHV-Nummer hat eine eigene Regel (App\Transition\SocialSecurityNumbers), die Bildverwendung ebenso (ImageConsent).
 */
final class HandoverFields
{
    /**
     * Tabelle bzw. Spalte mit JSON → Grund → Angaben
     *
     * @var array<string, array<string, list<string>>>
     */
    public const ALWAYS = [
        'transition_students' => [
            'Name und Identifikation' => ['family_name', 'given_name', 'born_on', 'external_ref'],
            'Kontakt' => ['street_address', 'postal_code', 'locality', 'phone'],
            'Entscheid Projektverantwortliche:r vom 02.01.2027' => ['nationality_code', 'first_language_code'],
            'Eigene Regel (SocialSecurityNumbers)' => ['social_security_number'],
        ],
        'transition_student_details' => ['Einteilung und Statistik' => ['gender']],
        'transition_student_details.personal' => [
            'Name' => ['salutation', 'call_name', 'all_given_names'],
            'Kontakt' => ['email', 'mobile_phone', 'address_type', 'country'],
            'Nationalität und Erstsprache als Text der Gemeindeliste' => ['nationality_text', 'first_language_text'],
            'Notfallkontakt' => ['emergency1_phone', 'emergency1_person', 'emergency2_phone', 'emergency2_person'],
            'Eigene Regel (ImageConsent)' => ['image_use'],
        ],
        'transition_student_details.schooling' => ['Klasse und Zuteilung' => ['division', 'teacher_text']],
        'transition_forms' => [
            'Zuteilung: Anmeldung an eine andere Schule' => ['is_registered_gymnasium', 'is_registered_private_school', 'is_registered_sport_school'],
        ],
        'placement_decisions' => [
            'Zuteilung' => ['division', 'parent_division', 'levels', 'parent_consent', 'decided_on', 'decided_place', 'parents_declared_on', 'parents_declared_place',
                'conversation_held_on', 'conversation_place', 'guardians_present', 'signed_form_received_on'],
            'Verfahren der neuen Schule' => ['stage', 'status', 'submitted_at', 'conversation_mode', 'referred_on', 'notified_on', 'decision_reference', 'hearing_held_on', 'hearing_absence',
                'referral_responsible', 'referral_recorded_at', 'appeal_filed_on', 'appeal_decided_on', 'appeal_outcome', 'appeal_division', 'appeal_reference', 'appeal_levels'],
            'Unterzeichnende der Schule' => ['school_head_name', 'secondary_teacher_name', 'school_head_email', 'secondary_teacher_email'],
        ],
    ];

    /** @var array<string, array<string, list<string>>> */
    public const WITH_CONSENT = [
        'transition_student_details' => ['Sonderschulung, Entscheid vom 02.01.2027' => ['isr']],
        'transition_student_details.personal' => ['Für den Schulbetrieb nicht nötig' => ['title', 'colloquial_language', 'origin_country', 'place_of_origin', 'moved_in_on']],
        'transition_student_details.schooling' => [
            'Werdegang' => ['curriculum', 'curriculum_status', 'external_school', 'entry_on', 'kindergarten_entry_on', 'previous_school_location', 'bista_school_type'],
        ],
        'transition_student_details.special' => [
            'Besondere Angaben' => ['religion', 'complaints', 'allergies', 'medication', 'remarks', 'diet', 'no_pork', 'food_allergies', 'diet_remarks'],
            'Sonderschulung als Text der Gemeindeliste' => ['isr_text'],
        ],
        'transition_forms' => [
            'Bemerkungen' => ['remarks', 'remarks_signed_place', 'remarks_signed_on', 'reopen_reason'],
            'Fördermassnahmen, bis die Schule die Liste der notwendigen genehmigt' => ['disadvantage_compensation', 'disadvantage_compensation_note'],
            'Verrät, dass es weitere Angaben gibt' => ['has_attachments', 'special_needs_required', 'special_needs_completed_at', 'special_needs_teacher_signed_on',
                'parents_confirmed_completeness_on', 'paper_signature_confirmed_at'],
            'Besondere Angaben' => ['special_attention', 'special_attention_note', 'records_access_status', 'records_access_acknowledged_on'],
        ],
        'transition_measures' => [
            'Fördermassnahmen, bis die Schule die Liste der notwendigen genehmigt' => ['measure_type', 'recommendation'],
            'Freitext, Vorgeschichte und Angaben zu Dritten' => ['detail', 'started_in', 'provider_name'],
        ],
        'transition_special_needs' => ['Fassungen der Beilage «Fördermassnahmen» je Lehrperson' => ['content', 'completed_at']],
        'placement_decisions' => ['Bemerkungen' => ['conversation_remark', 'file_note']],
    ];

    /** Braucht diese Angabe das Ja der Eltern? Unbekanntes ja. */
    public static function needsConsent(string $table, string $field): bool
    {
        return ! in_array($field, self::in(self::ALWAYS, $table), true);
    }

    /** @return list<string> Angaben einer Tabelle, die ohne Ja fehlen */
    public static function withConsent(string $table): array
    {
        return self::in(self::WITH_CONSENT, $table) ?: throw new LogicException('Unbekannte Tabelle: '.$table);
    }

    /** @return list<string> Felder der Gemeindeliste (Import, Lieferung), die ohne Ja fehlen; ihre Namen sind dieselben */
    public static function delivered(): array
    {
        return array_merge(...array_map(self::withConsent(...), ['transition_student_details', 'transition_student_details.personal', 'transition_student_details.schooling', 'transition_student_details.special']));
    }

    /**
     * @param  array<string, array<string, list<string>>>  $lists
     * @return list<string>
     */
    private static function in(array $lists, string $table): array
    {
        return array_merge(...array_values($lists[$table] ?? []));
    }
}
