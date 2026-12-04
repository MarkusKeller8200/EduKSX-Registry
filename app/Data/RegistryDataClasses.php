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
            ],
            'transition_rounds' => $standard + [
                'name' => self::I,
                'school_year_start' => self::I,
                'submission_due_on' => self::I,
                'second_submission_due_on' => self::I,
                'links_valid_until_on' => self::I,
                'status' => self::I,
                'closed_at' => self::I,
                'lock_version' => self::I,
                'deleted_at' => self::I,
            ],
            'sending_municipalities' => $standard + [
                'name' => self::I,
                'platform_id' => self::I,
                'import_column_map' => self::I,
                'lock_version' => self::I,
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
                'responsible_teacher_id' => self::I,
                'name' => self::I,
                'status' => self::I,
                'platform_id' => self::I,
                'lock_version' => self::I,
            ],
            'transition_students' => $standard + [
                'transition_round_id' => self::I,
                'transition_class_id' => self::I,
                'import_run_id' => self::I,
                'family_name' => self::P,
                'given_name' => self::P,
                'birth_year' => self::P,
                'external_ref' => self::P,
                'platform_id' => self::I,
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
                'remark' => self::S,
                'conversation_held_on' => self::S,
                'conversation_remark' => self::S,
                'parent_consent' => self::S,
                'parents_declared_on' => self::S,
                'decided_on' => self::S,
                'school_head_name' => self::P,
                'secondary_teacher_name' => self::P,
                'submitted_at' => self::I,
                'signed_form_received_on' => self::I,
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
