<?php

namespace App\Data;

use EduKSX\Core\Data\DataClass;

/**
 * Datenklasse je Spalte aller Tabellen des Moduls (DB-Standard B2). Daraus folgen Historie (nur «changed» ausser
 * öffentlich/intern), später Export und Löschung. Eingebunden im AppServiceProvider (DataClasses::define); der
 * Konformitätstest prüft, dass jede Spalte eine Klasse hat.
 */
final class RegistryDataClasses
{
    private const I = DataClass::Internal;

    private const P = DataClass::Personal;

    private const S = DataClass::Sensitive;

    private const X = DataClass::Secret;

    /** @return array<string, array<string, DataClass>> */
    public static function map(): array
    {
        $standard = ['id' => self::I, 'organization_id' => self::I, 'created_at' => self::I, 'updated_at' => self::I];

        return [
            'users' => $standard + [
                'name' => self::P,
                'email' => self::P,
                'password' => self::X,
                'role' => self::I,
                'two_factor_secret' => self::X,
                'two_factor_recovery_codes' => self::X,
                'two_factor_confirmed_at' => self::I,
                'two_factor_last_step' => self::I,
                'last_login_on' => self::I,
                'disabled_at' => self::I,
                'created_by_id' => self::I,
                'role_changed_at' => self::I,
                'protected_until' => self::I,
                'is_test_persona' => self::I,
            ],
            'role_requests' => $standard + [
                'target_user_id' => self::I,
                'requested_role' => self::I,
                'previous_role' => self::I,
                'mandate_reference' => self::I,
                'requested_by_id' => self::I,
                'status' => self::I,
                'decided_by_id' => self::I,
                'decided_at' => self::I,
                'expires_at' => self::I,
                'lock_version' => self::I,
            ],
            'transition_rounds' => $standard + [
                'name' => self::I,
                'school_year_start' => self::I,
                'submission_due_on' => self::I,
                'second_submission_due_on' => self::I,
                'links_valid_until_on' => self::I,
                'placement_requests_due_on' => self::I,
                'status' => self::I,
                'closed_at' => self::I,
                'reminder_days_before' => self::I,
                'lock_version' => self::I,
                'deleted_at' => self::I,
            ],
            'sending_municipalities' => $standard + [
                'name' => self::I,
                'platform_id' => self::I,
                'import_column_map' => self::I,
                'lock_version' => self::I,
                // Funktionsadressen der Gemeinde, keine Personennamen (Auflage 97)
                'contact_email' => self::I,
                'contact_phone' => self::I,
                'has_agreement' => self::I,
                'agreement_signed_on' => self::I,
                'agreement_location' => self::I,
                'archived_at' => self::I,
                'sort_order' => self::I,
            ],
            'sending_schools' => $standard + [
                'sending_municipality_id' => self::I,
                'name' => self::I,
                'platform_id' => self::I,
                'lock_version' => self::I,
            ],
            'transition_teachers' => $standard + [
                'transition_round_id' => self::I,
                'family_name' => self::P,
                'given_name' => self::P,
                'phone' => self::P,
                'email' => self::P,
                'email_normalized' => self::P,
                'platform_id' => self::I,
                'lock_version' => self::I,
            ],
            'transition_classes' => $standard + [
                'transition_round_id' => self::I,
                'sending_school_id' => self::I,
                'name' => self::I,
                'status' => self::I,
                'deadline_extended_until' => self::I,
                'platform_id' => self::I,
                'lock_version' => self::I,
            ],
            'transition_class_teachers' => $standard + [
                'transition_class_id' => self::I,
                'transition_teacher_id' => self::I,
            ],
            'transition_students' => $standard + [
                'transition_round_id' => self::I,
                'transition_class_id' => self::I,
                'import_run_id' => self::I,
                'family_name' => self::P,
                'given_name' => self::P,
                'born_on' => self::P,
                // K3 AHV-Nummer und K2 erweiterte Personalien (nur «changed» in der Historie)
                'social_security_number' => self::S,
                'nationality_code' => self::S,
                'first_language_code' => self::S,
                'street_address' => self::P,
                'postal_code' => self::P,
                'locality' => self::P,
                'phone' => self::P,
                'personal_data_reviewed_at' => self::I,
                'external_ref' => self::P,
                'platform_id' => self::I,
                'lock_version' => self::I,
            ],
            'transition_guardians' => $standard + [
                'transition_student_id' => self::I,
                'import_run_id' => self::I,
                'position' => self::I,
                'relationship_type' => self::P,
                'last_name' => self::P,
                'first_name' => self::P,
                'email' => self::P,
                'mobile_phone' => self::P,
                'platform_id' => self::I,
                'lock_version' => self::I,
            ],
            'transition_forms' => $standard + [
                'transition_student_id' => self::I,
                'is_registered_gymnasium' => self::S,
                'is_registered_private_school' => self::S,
                'remarks' => self::S,
                'remarks_signed_place' => self::P,
                'remarks_signed_on' => self::P,
                // K4 Rückseite
                'disadvantage_compensation' => self::S,
                'disadvantage_compensation_note' => self::S,
                'special_attention' => self::S,
                'special_attention_note' => self::S,
                'special_needs_completed_at' => self::I,
                'special_needs_teacher_signed_on' => self::S,
                'parents_confirmed_completeness_on' => self::S,
                'records_access_status' => self::S,
                'records_access_acknowledged_on' => self::S,
                'paper_signature_confirmed_at' => self::I,
                'submitted_at' => self::I,
                // Wiederöffnen durch die Verwaltung (#19); Begründung kann Angaben zum Kind enthalten
                'reopened_at' => self::I,
                'reopen_reason' => self::S,
                'lock_version' => self::I,
            ],
            'transition_measures' => $standard + [
                'transition_student_id' => self::I,
                'measure_type' => self::S,
                'detail' => self::S,
                'started_in' => self::S,
                'provider_name' => self::S,
                'recommendation' => self::S,
                'lock_version' => self::I,
            ],
            'import_runs' => $standard + [
                'transition_round_id' => self::I,
                'sending_municipality_id' => self::I,
                'started_by_id' => self::I,
                'file_sha256' => self::I,
                'file_format' => self::I,
                'file_encoding' => self::I,
                'status' => self::I,
                'source_columns' => self::I,
                'dropped_columns' => self::I,
                'column_map' => self::I,
                'row_count' => self::I,
                'error_count' => self::I,
                'duplicate_count' => self::I,
                'created_count' => self::I,
                'applied_at' => self::I,
                'discarded_at' => self::I,
                'lock_version' => self::I,
            ],
            'import_rows' => $standard + [
                'import_run_id' => self::I,
                'line_number' => self::I,
                'values' => self::P,
                'error_codes' => self::I,
                'duplicate_kind' => self::I,
                'existing_student_id' => self::I,
                'difference_codes' => self::I,
                'warning_codes' => self::I,
            ],
            'access_links' => $standard + [
                'transition_class_id' => self::I,
                'transition_teacher_id' => self::I,
                'token_hash' => self::X,
                'expires_at' => self::I,
                'sent_at' => self::I,
                'revoked_at' => self::I,
                'locked_at' => self::I,
                'failed_code_attempts' => self::I,
                'last_used_at' => self::I,
                'lock_version' => self::I,
            ],
            'one_time_codes' => $standard + [
                'access_link_id' => self::I,
                'code_hash' => self::X,
                'expires_at' => self::I,
                'attempt_count' => self::I,
                'consumed_at' => self::I,
            ],
            'placement_decisions' => $standard + [
                'transition_student_id' => self::I,
                'stage' => self::I,
                // Stand des Formulars, nicht abgeleitet aus der Zuteilung (Auflage 12)
                'status' => self::I,
                'division' => self::S,
                'decided_place' => self::P,
                'conversation_held_on' => self::S,
                'conversation_place' => self::P,
                'conversation_remark' => self::S,
                'parent_consent' => self::S,
                'parents_declared_on' => self::S,
                'parents_declared_place' => self::P,
                'decided_on' => self::S,
                'school_head_name' => self::P,
                'secondary_teacher_name' => self::P,
                'submitted_at' => self::I,
                'signed_form_received_on' => self::I,
                'lock_version' => self::I,
            ],
            // Schullaufbahn (#32): Personalien nur zum Erkennen bis zur Synchronisation mit connect
            'learners' => $standard + [
                'family_name' => self::P,
                'given_name' => self::P,
                'born_on' => self::P,
                'platform_id' => self::I,
                'lock_version' => self::I,
            ],
            'career_events' => $standard + [
                'learner_id' => self::I,
                'event_type' => self::P,
                'occurred_on' => self::P,
                'school_year_start' => self::P,
                'school_level' => self::P,
                'grade' => self::P,
                // Abteilung und Bemerkung besonders schützenswert (verschlüsselt, nur «changed» in der Historie)
                'division' => self::S,
                'origin_school' => self::P,
                'destination_school' => self::P,
                'note' => self::S,
                'recorded_by_id' => self::I,
                'lock_version' => self::I,
            ],
            'email_dispatches' => $standard + [
                'transition_round_id' => self::I,
                'access_link_id' => self::I,
                'message_type' => self::I,
                'recipient_email' => self::P,
                'status' => self::I,
                'smtp_message_id' => self::I,
                'error_code' => self::I,
                'sent_at' => self::I,
            ],
        ];
    }
}
