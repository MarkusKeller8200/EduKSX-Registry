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
                'email_unconfirmed_since' => self::I,
                'confirmed_email' => self::P,
                'email_changed_at' => self::I,
                // Zurücksetzen und Sperren über den Core (#532); der Grund als P, damit die Änderungshistorie keinen Wert zeigt
                'password_set_by_other_at' => self::I,
                'lock_cause' => self::P,
                'ident_locked_at' => self::I,
                'locked_by_id' => self::I,
                'created_by_id' => self::I,
                'role_changed_at' => self::I,
                // Zusatzrolle «Auskunft» (#23, Auflage 949): nur Zeitpunkt der Zuweisung
                'subject_access_at' => self::I,
                'protected_until' => self::I,
                // von Ident gemeldet; Antrag auf Löschung mit Geschäftsnummer (#436)
                'ident_held' => self::I,
                'ident_held_at' => self::I,
                'deletion_requested_at' => self::I,
                'deletion_requested_by_id' => self::I,
                'deletion_reference' => self::I,
                'deletion_learner' => self::I,
                'protected_at' => self::I,
                'is_test_persona' => self::I,
                // Notfallkonto 1 oder 2 (#432): gehört keiner Person
                'emergency_no' => self::I,
                // aus Ident entstanden, ohne eigenes Passwort; Grund einer Sperre durch die Registry (#432 C2)
                'ident_only_at' => self::I,
                'lock_reason' => self::I,
                // angekündigtes Ende und Aussetzung eines Zugangs der Schulverwaltung Primar (1630)
                'primary_access_ends_on' => self::I,
                'primary_access_end' => self::I,
                'primary_access_paused_at' => self::I,
                'ident_rested_at' => self::I,
                'ident_ended_at' => self::I,
                'ident_login_due_on' => self::I,
                // seither nur für den Halt angemeldet (#508)
                'ident_hold_only_on' => self::I,
                'transition_linked_on' => self::I,
                // Öffnen von Hand nach abgelaufener Frist (#481)
                'ident_reopened_count' => self::I,
                'ident_last_reopening' => self::I,
                // Öffnen nach Prüfung zu zweit, «Behalten», Ruhen der Frist (#484)
                'ident_reviewed_reopening' => self::I,
                'reopening_requested_at' => self::I,
                'reopening_requested_by_id' => self::I,
                'reopening_reason' => self::I,
                'ident_kept_at' => self::I,
                'ident_kept_reason' => self::I,
                'ident_login_paused_days' => self::I,
                'ident_login_paused_on' => self::I,
                'sending_municipality_id' => self::I,
            ],
            // Zurücksetzen des zweiten Faktors (#532): Link und Code nur als Hash
            'account_factor_resets' => $standard + [
                'account_id' => self::I,
                'status' => self::I,
                'requested_by_id' => self::I,
                'confirmed_by_id' => self::I,
                'token_hash' => self::I,
                'code_hash' => self::I,
                'attempts' => self::I,
                'reset_at' => self::I,
                'expires_at' => self::I,
            ],
            // Verknüpfung mit EduKSX-Ident (#430): Kennung der Person bei Ident, pseudonym, aber Personendaten (Auflage 1303)
            'identity_links' => [
                'id' => self::I,
                'issuer' => self::I,
                'subject' => self::P,
                'account_id' => self::I,
                'tenant_id' => self::P,
                'object_id' => self::P,
                'linked_at' => self::I,
            ],
            // Sperre nach dem Lösen durch die Verwaltung (#442, Auflage 1336): keine Kennung aus Ident
            'identity_link_blocks' => [
                'id' => self::I,
                'account_id' => self::I,
                'issuer' => self::I,
                'blocked_at' => self::I,
                'released_until' => self::I,
                'unclear_since' => self::I,
                'triggered_by_ids' => self::P,
                'involved_ids' => self::P,
                'released_to_id' => self::I,
            ],
            // Anfragen an die Kontoverwaltung (Core #500, #477, Auflage 1463)
            'identity_link_requests' => [
                'id' => self::I,
                'issuer' => self::I,
                'identity_key' => self::P,
                'code_key' => self::P,
                'account_id' => self::I,
                'target_id' => self::I,
                'decision' => self::I,
                'requested_at' => self::P,
                'expires_at' => self::I,
            ],
            // Gelöste Identitäten zur Sperre (#432, Auflage 1455): nur ein HMAC der Kennung
            'identity_link_block_identities' => [
                'id' => self::I,
                'account_id' => self::I,
                'issuer' => self::I,
                'identity_key' => self::P,
                'expires_at' => self::I,
            ],
            // Vermerke aus dem Bestandsabgleich (#431): keine Kennung aus Ident
            'ident_reconciliation_marks' => [
                'id' => self::I,
                'account_id' => self::I,
                'organization_id' => self::I,
                'status' => self::I,
                'state_id' => self::I,
                'run_id' => self::I,
                'first_seen_at' => self::I,
                'recount' => self::I,
                'confirmed_by_ids' => self::P,
            ],
            // Personen der Schulverwaltung einer Primarschulgemeinde (#159 Teil A): Personendaten Mitarbeitende wie
            // users.name; Notiz ohne Angaben zu Kindern, Gesundheit oder Beurteilungen (Auflage 431)
            'primary_office_profiles' => [
                'user_id' => self::I,
                'organization_id' => self::I,
                'given_name' => self::P,
                'family_name' => self::P,
                'function_title' => self::P,
                'contact_for' => self::P,
                'phone_direct' => self::P,
                'note' => self::P,
                'requested_by_id' => self::I,
                'confirmed_at' => self::I,
                'confirmed_by_id' => self::I,
                'lock_version' => self::I,
                'created_at' => self::I,
                'updated_at' => self::I,
            ],
            // Lieferaufträge an die Primarschulgemeinden (#111): nur IDs, Frist und Zeitpunkte
            'municipality_deliveries' => $standard + [
                'transition_round_id' => self::I,
                'sending_municipality_id' => self::I,
                'due_on' => self::I,
                'invited_at' => self::I,
                'invited_by_id' => self::I,
                'invited_user_id' => self::I,
                'last_reminded_at' => self::I,
                'delivered_at' => self::I,
                'delivered_by_id' => self::I,
                'import_run_id' => self::I,
                // Abschluss der Lieferung (#159 Teil B, Paket I2)
                'completed_at' => self::I,
                'completed_by_id' => self::I,
                'completed_automatically' => self::I,
                // mit dem Abschluss der Einschulung beendet (#510)
                'ended_at' => self::I,
                'lock_version' => self::I,
            ],
            'role_requests' => $standard + [
                'target_user_id' => self::I,
                'requested_role' => self::I,
                'previous_role' => self::I,
                'mandate_reference' => self::I,
                'requested_by_id' => self::I,
                'status' => self::I,
                'decided_by_id' => self::I,
                'decider_deleted' => self::I,
                'decided_at' => self::I,
                'expires_at' => self::I,
                'lock_version' => self::I,
            ],
            // Übertritt für EduKSX-Ident (#510, UT2): nur zufällige Kennungen, Zustand und Nummer
            'transition_scopes' => $standard + [
                'transition_round_id' => self::I,
                'reference' => self::I,
                'school_year_start' => self::I,
                'state' => self::I,
                'sequence' => self::I,
                'closed_at' => self::I,
                'reported_at' => self::I,
                'confirmed_sequence' => self::I,
                'confirmed_at' => self::I,
                'final_report' => self::I,
                'attempts' => self::I,
                'next_attempt_at' => self::I,
                'last_error' => self::I,
                'access_checked_at' => self::I,
                'access_error' => self::I,
                'access_unknown' => self::I,
            ],
            'transition_scope_municipalities' => $standard + [
                'transition_scope_id' => self::I,
                'sending_municipality_id' => self::I,
                'reference' => self::I,
                'proposed_at' => self::I,
            ],
            'transition_scope_classes' => $standard + [
                'transition_scope_id' => self::I,
                'transition_class_id' => self::I,
                'sending_municipality_id' => self::I,
                'reference' => self::I,
            ],
            // Zugänge abgebender Schulgemeinden über EduKSX-Ident (#510 Paket 6): Verweise; Personendatum ist nur die Adresse
            'transition_claims' => $standard + [
                'end_assignment' => self::I,
                'transition_scope_id' => self::I,
                'claim_id' => self::I,
                'assignment_id' => self::I,
                'attempts' => self::I,
                'next_attempt_at' => self::I,
            ],
            'transition_lead_invitations' => $standard + [
                'anchored' => self::I,
                'state' => self::I,
                'transition_claim_id' => self::I,
                'codes_sent' => self::I,
                'mail_sent_at' => self::I,
                'verified_by_id' => self::I,
                'verified_at' => self::I,
                'handover_nonce' => self::X,
                'handover_ends_at' => self::I,
                'expires_at' => self::I,
                'transition_scope_municipality_id' => self::I,
                'email' => self::P,
                'invited_by_id' => self::I,
                'replaces_user_id' => self::I,
            ],
            'transition_lead_bindings' => $standard + [
                'renewal_reminded_at' => self::I,
                'anchored' => self::I,
                'assignment_id' => self::I,
                'user_id' => self::I,
                'ends_on' => self::I,
                'held_at' => self::I,
                'transition_scope_municipality_id' => self::I,
            ],
            // Fristenlauf bei eingeschränkter Bearbeitung (#506): nur Kennungen und Zeiten, ohne Grund und Geschäftsnummer
            'restriction_periods' => $standard + [
                'restriction_id' => self::I,
                'resource' => self::I,
                'record_id' => self::I,
                'restricted_at' => self::I,
                'lifted_at' => self::I,
            ],
            'transition_assignment_proposals' => $standard + [
                'anchored' => self::I,
                'state' => self::I,
                'transition_claim_id' => self::I,
                'codes_sent' => self::I,
                'mail_sent_at' => self::I,
                'verified_by_id' => self::I,
                'verified_at' => self::I,
                'handover_nonce' => self::X,
                'handover_ends_at' => self::I,
                'expires_at' => self::I,
                'transition_scope_class_id' => self::I,
                'transition_class_id' => self::I,
                'transition_teacher_id' => self::I,
                'transition_lead_binding_id' => self::I,
                'proposed_again_at' => self::I,
            ],
            'transition_assignment_bindings' => $standard + [
                'renewal_reminded_at' => self::I,
                'anchored' => self::I,
                'assignment_id' => self::I,
                'user_id' => self::I,
                'ends_on' => self::I,
                'held_at' => self::I,
                'transition_scope_class_id' => self::I,
                'transition_class_id' => self::I,
                'transition_teacher_id' => self::I,
            ],
            'transition_rounds' => $standard + [
                'name' => self::I,
                'school_year_start' => self::I,
                'submission_due_on' => self::I,
                'second_submission_due_on' => self::I,
                'links_valid_until_on' => self::I,
                // Ende des Zugangs für abgebende Schulen und Eltern (#510)
                'access_ends_on' => self::I,
                'reopened_at' => self::I,
                'restored_at' => self::I,
                'restored_backup_at' => self::I,
                'placement_requests_due_on' => self::I,
                'status' => self::I,
                'closed_at' => self::I,
                'reminder_days_before' => self::I,
                // Terminplan nach Handreichung VSA (#66, U28)
                'info_event_on' => self::I,
                'preliminary_talk_due_on' => self::I,
                'assessment_due_on' => self::I,
                // Zeitplan Gespräche ohne Einigung (#213, Auflage 670): nur Termine
                'second_talk_report_due_on' => self::I,
                'second_talks_from_on' => self::I,
                'board_meeting_on' => self::I,
                'effective_on' => self::I,
                'lock_version' => self::I,
                'deleted_at' => self::I,
                'career_transferred_at' => self::I,
                // Sek-Modell der Einschulung (#124)
                'divisions' => self::I,
                'level_subjects' => self::I,
                'levels' => self::I,
                // Sek-Formular der Einschulung (#124, M6)
                'school_form' => self::I,
                // Fassung der Formulare (#825)
                'form_version' => self::I,
                // Rückseite K4 der Einschulung (#124, M6, Entscheid B)
                'special_needs_page' => self::I,
                // Abschlussvermerk der Klasseneinteilung (#31, F8, Auflage 531)
                'placement_completed_at' => self::I,
                'placement_completed_by_id' => self::I,
                // weitere Termine (#329) und Frist Unterschriften (#326): nur Termine
                'template_sent_on' => self::I,
                'data_delivery_due_on' => self::I,
                'links_sent_on' => self::I,
                'signatures_due_on' => self::I,
                'attachments_due_on' => self::I,
                'decision_letters_on' => self::I,
                // Aufnahmeprüfung und Einteilung (#563): nur Termine
                'gymnasium_exam_on' => self::I,
                'gymnasium_results_on' => self::I,
                'placement_from_on' => self::I,
                'placement_to_on' => self::I,
                // Vorinformation (#577): nur Termin
                'pre_information_on' => self::I,
                // Übertrittsgespräche, Entscheid bei Uneinigkeit, erste Umstufung (#580): nur Termine
                'transfer_talks_from_on' => self::I,
                'transfer_talks_to_on' => self::I,
                'board_decision_due_on' => self::I,
                'first_regrading_on' => self::I,
                // Klassenzuteilung im Elternzugang (#739): nur Termin
                'class_announcement_on' => self::I,
                // Termine auf der öffentlichen Seite für Eltern (#724, U106)
                // Freitext, die Historie hält nur «changed» fest (Auflage 2157)
                'info_event_place' => self::P,
                'parent_dates_published_at' => self::I,
                // Hinweise je Termin (#573): Freitext, die Historie hält nur «changed» fest
                'schedule_notes' => self::P,
                // Bestätigte Überschneidungen (#666): Termin und Prüfwert, ohne Person
                'schedule_confirmations' => self::I,
                'planned_class_sizes' => self::I,
                // Fristen, an die erinnert ist (#668): Termin und Datum, ohne Person
                'schedule_reminders' => self::I,
                // Verantwortliche Personen der Planung (#571): Konto, Funktion, Telefon; simulierte Testmail nur Zeitpunkt
                'administration_contact_id' => self::I,
                'administration_contact_function' => self::P,
                'administration_contact_phone' => self::P,
                'technology_contact_id' => self::I,
                'technology_contact_function' => self::P,
                'technology_contact_phone' => self::P,
                'mail_test_simulated_at' => self::I,
            ],
            // Bestätigungen der Planung (#571)
            'transition_planning_confirmations' => $standard + [
                'transition_round_id' => self::I,
                'point' => self::I,
                'confirmed_by_id' => self::I,
                'confirmed_at' => self::I,
                'fingerprint' => self::P,
            ],
            // Datenübernahme (#645): nur Art, Zeit und Anzahl
            'transition_data_transfers' => $standard + [
                'transition_round_id' => self::I,
                'kind' => self::I,
                'recorded_at' => self::I,
                'student_count' => self::I,
                'with_social_security_number' => self::I,
            ],
            'sending_municipalities' => $standard + [
                // Organisation in EduKSX-Ident (#1045, Auflage 2656)
                'ident_organization_id' => self::I,
                'name' => self::I,
                'platform_id' => self::I,
                'import_column_map' => self::I,
                'lock_version' => self::I,
                // Funktionsadressen der Gemeinde, keine Personennamen (Auflage 97)
                'contact_email' => self::I,
                'domain' => self::I,
                'teacher_email_domains' => self::I,
                // Kürzel, keine Adresse (#896)
                'escola_key' => self::I,
                'contact_phone' => self::I,
                // Anschrift für Briefe und Funktionsadressen der Schulleitungen (#581, Auflage 1590)
                'postal_name' => self::I,
                'postal_street' => self::I,
                'postal_locality' => self::I,
                'school_head_emails' => self::I,
                'has_agreement' => self::I,
                'agreement_signed_on' => self::I,
                'agreement_location' => self::I,
                'agreement_sent_at' => self::I,
                'archived_at' => self::I,
                'sort_order' => self::I,
                // Mail-Signatur der Schulverwaltung Primar (#315): Freitext, kann trotz Hinweis Namen enthalten; Historie ohne Wert (#971)
                'mail_signature' => self::P,
                // Verzicht auf das Übertrittsgespräch zugelassen (#879)
                'talk_waiver_allowed' => self::I,
            ],
            'sending_schools' => $standard + [
                'sending_municipality_id' => self::I,
                'name' => self::I,
                'name_key' => self::I,
                // Anschrift (#596): ohne Personennamen (Hinweis am Feld, Auflage 1590)
                'postal_street' => self::I,
                'postal_locality' => self::I,
                'platform_id' => self::I,
                'lock_version' => self::I,
            ],
            // nur Zahlen (#615); kein Verweis auf ein Kind
            'transition_statistics' => $standard + [
                'transition_round_id' => self::I,
                'metric' => self::I,
                'value_key' => self::I,
                'municipality_name' => self::I,
                'school_name' => self::I,
                'class_name' => self::I,
                'students_count' => self::I,
                'published_as' => self::I,
            ],
            // Schulleitungen der Primar je Einschulung (#596, Auflage 1595)
            'sending_school_heads' => $standard + [
                'transition_round_id' => self::I,
                'sending_school_id' => self::I,
                'given_name' => self::P,
                'family_name' => self::P,
                'email' => self::P,
                'email_normalized' => self::P,
                'lock_version' => self::I,
            ],
            'transition_teachers' => $standard + [
                // Austritt gemeldet (#1045): nur der Zeitpunkt
                'departed_at' => self::P,
                'transition_round_id' => self::I,
                'sending_municipality_id' => self::I,
                'family_name' => self::P,
                'given_name' => self::P,
                'phone' => self::P,
                'email' => self::P,
                'email_normalized' => self::P,
                // dienstliche Notiz der Primar (#180): verschlüsselt, in der Historie nur «geändert» (Auflage 511)
                'note' => self::S,
                // Kalender-Abo der KLP (#290, Auflage 1142): geheime Adresse, verschlüsselt, Historie ohne Wert
                'calendar_feed_url' => self::X,
                'platform_id' => self::I,
                'lock_version' => self::I,
            ],
            'transition_classes' => $standard + [
                'transition_round_id' => self::I,
                'sending_school_id' => self::I,
                'sending_municipality_id' => self::I,
                'name' => self::I,
                'name_key' => self::I,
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
                'sending_municipality_id' => self::I,
                // BISTA-Ampel (#159 Teil B): nur ob Pflichtfelder fehlen, nie Werte
                'bista_missing_mask' => self::P,
                // von der Primarverwaltung selbst erfasste Felder (RS9): nur Feldnamen
                'delivery_fields' => self::P,
                // von anderer Seite geleerte Felder (#905): nur Feldnamen
                'delivery_withheld' => self::P,
                'import_run_id' => self::I,
                'family_name' => self::P,
                'given_name' => self::P,
                'born_on' => self::P,
                // K3 AHV-Nummer und K2 erweiterte Personalien (nur «changed» in der Historie)
                'social_security_number' => self::S,
                // Nachtrag oder Abweichung (#1081): nur Art und Zeitpunkt
                'social_security_number_note' => self::S,
                'social_security_number_noted_at' => self::S,
                'nationality_code' => self::S,
                'first_language_code' => self::S,
                'street_address' => self::P,
                'postal_code' => self::P,
                'locality' => self::P,
                'phone' => self::P,
                'personal_data_reviewed_at' => self::I,
                'personal_data_confirmed_at' => self::I,
                'schooling_reviewed_at' => self::I,
                'external_ref' => self::P,
                'platform_id' => self::I,
                'lock_version' => self::I,
                // Escola (#17): bestätigte Zuordnung zur Schüler-ID in Escola (Auflage 158)
                'escola_student_id' => self::P,
                'escola_link_confirmed_at' => self::I,
                'escola_link_confirmed_by_id' => self::I,
                // Übernahme in die Schullaufbahn (#81)
                'learner_id' => self::I,
                'career_transferred_at' => self::I,
                // «Kontaktangaben geschützt» (#841): ohne Grund, Historie ohne Wert
                'contact_protected_at' => self::S,
                // Einwilligung beim Übertritt (#1081): Nein und Löschung ohne wer und was
                'handover_informed_at' => self::P,
                'handover_refused_at' => self::S,
                'handover_erased_at' => self::S,
                // «nicht eintretend» (#67, U31): ohne Grund; Historie nur «changed» (Auflagen 93, 194)
                'not_entering_at' => self::P,
                // Resultat nach dem Abschluss (#324, Auflage 1231): Historie ohne Wert
                'exit_outcome' => self::S,
                'exit_outcome_at' => self::I,
                'exit_outcome_by_id' => self::S,
            ],
            // weitere Angaben der Gemeindeliste (#159 Teil B, Übernahme in Escola): Historie nur «changed»
            'transition_student_details' => $standard + [
                'transition_student_id' => self::I,
                'gender' => self::S,
                'isr' => self::S,
                // enthält auch Herkunftsland, Heimatort und Umgangssprache (B2b, Plan «Felder nach Zweck» Z9)
                'personal' => self::S,
                'schooling' => self::S,
                'special' => self::S,
                'lock_version' => self::I,
            ],
            'transition_guardians' => $standard + [
                'delivery_fields' => self::P,
                // von anderer Seite geleerte Felder (#905): nur Feldnamen
                'delivery_withheld' => self::P,
                'transition_student_id' => self::I,
                'import_run_id' => self::I,
                'position' => self::I,
                'relationship_type' => self::P,
                // erziehungs- oder nur informationsberechtigt (#877): Historie ohne Wert
                'authority' => self::S,
                'last_name' => self::P,
                'first_name' => self::P,
                'email' => self::P,
                'mobile_phone' => self::P,
                'details' => self::P,
                'platform_id' => self::I,
                'lock_version' => self::I,
                // Vermerk «keine Zustellung» (#327, Auflage 1235): ohne Grund, Historie ohne Wert
                'no_delivery_at' => self::S,
                // «Darf die Adresse des Kindes sehen» (#874): ohne Grund, Historie ohne Wert
                'address_released_at' => self::S,
                // Bildverwendung (#878): Einwilligung der Person, Historie ohne Wert
                'image_recording' => self::S,
                'image_sharing' => self::S,
                'image_answered_at' => self::S,
                // Einwilligung beim Übertritt (#1081): Historie ohne Wert
                'handover_consent' => self::S,
                'handover_answered_at' => self::S,
                'handover_text' => self::I,
            ],
            'transition_forms' => $standard + [
                'transition_student_id' => self::I,
                'is_registered_gymnasium' => self::S,
                'is_registered_private_school' => self::S,
                'is_registered_sport_school' => self::S,
                'has_attachments' => self::S,
                'remarks' => self::S,
                'remarks_signed_place' => self::P,
                'remarks_signed_on' => self::P,
                // K4 Rückseite; schon «erforderlich» ist K4 (Z7, #202, Auflage 632): Historie ohne Wert
                'special_needs_required' => self::S,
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
                'form_paper_confirmed_at' => self::I,
                'submitted_at' => self::I,
                // Wiederöffnen durch die Verwaltung (#19); Begründung kann Angaben zum Kind enthalten
                'reopened_at' => self::I,
                'reopen_reason' => self::S,
                // feste Kategorie statt Freitext (#86, Auflage 139)
                'reopen_reason_category' => self::I,
                // Gespräch voraussichtliche Zuteilung je Kind (#66, U34)
                'preliminary_talk_on' => self::S,
                // geplantes Datum des Standortgesprächs (#744, U103) und Freigabe für den Elternzugang
                'preliminary_talk_planned_on' => self::S,
                'preliminary_talk_shared_at' => self::P,
                // mit wem es vereinbart ist, und Schutz (#1080)
                'preliminary_talk_guardian_id' => self::S,
                'preliminary_talk_restricted' => self::S,
                // Mail mit dem Datum an die Sek (#744): nur wann und für welches Datum, nie an wen
                'talk_notice_at' => self::P,
                'talk_notice_for' => self::S,
                // Prüfstand der Sek-Verwaltung (#113): nur Zeitpunkt und prüfende Person
                'reviewed_at' => self::I,
                'reviewed_by_id' => self::I,
                // Anlass der erneuten Prüfung (#691): feste Kategorie ohne Quelle
                'review_cause' => self::I,
                // Vermerk «Mit den Eltern geprüft» der Klassenlehrperson (#193, Auflage 602): nur Zeitpunkt
                'data_checked_at' => self::I,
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
            // Fassungen der Beilage je Lehrperson (#1044)
            'transition_special_needs' => $standard + [
                'transition_student_id' => self::I,
                'origin' => self::I,
                'transition_class_id' => self::I,
                'transition_teacher_id' => self::I,
                'content' => self::S,
                'completed_at' => self::S,
                'lock_version' => self::I,
            ],
            'import_runs' => $standard + [
                'transition_round_id' => self::I,
                'sending_municipality_id' => self::I,
                'started_by_id' => self::I,
                'file_sha256' => self::I,
                'source' => self::I,
                'file_format' => self::I,
                'file_encoding' => self::I,
                'status' => self::I,
                'source_columns' => self::I,
                'dropped_columns' => self::I,
                'denied_groups' => self::I,
                'column_map' => self::I,
                'row_count' => self::I,
                'error_count' => self::I,
                'duplicate_count' => self::I,
                'created_count' => self::I,
                'bista_incomplete_count' => self::I,
                'unassigned_count' => self::I,
                // Importprotokoll (#627, Auflage 1682): ohne Werte; die Historie hält nur «changed» fest
                'report' => self::P,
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
                // Abgleich Schulhaus/Klasse/KLP: nur Art und IDs (#159 Teil B, Paket I2)
                'matches' => self::I,
                // Entscheid und Namen der korrigierten Felder (#627)
                'resolution' => self::I,
                'corrected_fields' => self::I,
            ],
            'access_links' => $standard + [
                'transition_class_id' => self::I,
                'transition_teacher_id' => self::I,
                'guest_access_id' => self::I,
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
                // Abteilungswunsch der Eltern beim ZE1 ohne Einigung (#214, Auflage 672)
                'parent_division' => self::S,
                // Anforderungsstufen (#124): wie die Abteilung besonders schützenswert
                'levels' => self::S,
                'decided_place' => self::P,
                'conversation_held_on' => self::S,
                'conversation_place' => self::P,
                'conversation_remark' => self::S,
                // welche der erfassten Personen am Gespräch war (#831, Auflage 2243)
                'guardians_present' => self::S,
                // Aktennotiz zum Zweitgespräch (#325, Auflage 1234)
                'file_note' => self::S,
                'parent_consent' => self::S,
                'parents_declared_on' => self::S,
                'parents_declared_place' => self::P,
                'decided_on' => self::S,
                'school_head_name' => self::P,
                'secondary_teacher_name' => self::P,
                // ZE2 über Deepsign (#16, E3): Adressen für die Einladung, verschlüsselt
                'school_head_email' => self::P,
                'secondary_teacher_email' => self::P,
                'submitted_at' => self::I,
                'signed_form_received_on' => self::I,
                // Korrespondenzweg beim ZE1 (#66, U35)
                'conversation_mode' => self::S,
                // Stufe 3 Schulpflege und Rekurs (#66, U29, U38); Geschäftsnummern, Ergebnis und Abteilung verschlüsselt
                'referred_on' => self::S,
                // Nachweis der Überweisung (#829): wer, ohne Namen, und wann erfasst
                'referral_responsible' => self::S,
                'referral_recorded_at' => self::S,
                // Datum der durchgeführten Anhörung (#706, U92)
                'hearing_held_on' => self::S,
                // Entscheid ohne Anhörung: Grund (#830)
                'hearing_absence' => self::S,
                'notified_on' => self::S,
                'decision_reference' => self::S,
                'appeal_filed_on' => self::S,
                'appeal_decided_on' => self::S,
                'appeal_outcome' => self::S,
                'appeal_division' => self::S,
                // neue Anforderungsstufen bei «geändert» (#124, Auflage 320)
                'appeal_levels' => self::S,
                'appeal_reference' => self::S,
                'lock_version' => self::I,
            ],
            // Digitale Unterschrift über Deepsign (#16): Auftrag ohne Personendaten, Unterzeichnende ohne Adressen
            'signature_requests' => $standard + [
                'transition_student_id' => self::I,
                'document_kind' => self::I,
                'includes_second_stage' => self::I,
                'status' => self::I,
                'provider' => self::I,
                'provider_document_id' => self::I,
                'webhook_token_hash' => self::X,
                'sent_sha256' => self::I,
                'signed_sha256' => self::I,
                'initiated_by_type' => self::I,
                'initiated_by_access_link_id' => self::I,
                'initiated_by_user_id' => self::I,
                'sent_at' => self::I,
                'completed_at' => self::I,
                'stored_at' => self::I,
                'remote_deleted_at' => self::I,
                'withdrawn_at' => self::I,
                'round_ended_at' => self::I,
                'last_polled_at' => self::I,
                'next_poll_at' => self::I,
                'failure_code' => self::I,
                'attempts' => self::I,
                'lock_version' => self::I,
            ],
            'signature_signees' => $standard + [
                'signature_request_id' => self::I,
                'role' => self::I,
                'transition_teacher_id' => self::I,
                'transition_guardian_id' => self::I,
                'signing_order' => self::I,
                'signature_field' => self::I,
                'provider_signee_ref' => self::I,
                'signed_at' => self::P,
                'declined_at' => self::P,
            ],
            // signiertes PDF (Formular K1–K2 bzw. Rückseite K4), verschlüsselt
            'signed_documents' => $standard + [
                'signature_request_id' => self::I,
                'key_ref' => self::I,
                'content' => self::S,
                'sha256' => self::I,
                'size_bytes' => self::I,
                'signed_at' => self::I,
                'delete_after' => self::I,
                'transferred_at' => self::I,
            ],
            // Protokoll der Übertragung ins Escola-Dossier (#17, Auflage 160): ohne Namen, Inhalte, Fremdtexte
            'escola_transfers' => $standard + [
                'transition_student_id' => self::I,
                'signed_document_id' => self::I,
                'document_kind' => self::I,
                'escola_student_id' => self::P,
                'escola_file_id' => self::P,
                'dry_run' => self::I,
                'status' => self::I,
                'error_code' => self::I,
                'performed_by_id' => self::I,
                'performed_at' => self::I,
                'undone_at' => self::I,
                'undone_by_id' => self::I,
                // Sammellauf (#116): Kennung des Laufs, ohne Personenbezug
                'batch_id' => self::I,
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
                // Anforderungsstufen aus der Übernahme (#124, Auflage 320)
                'levels' => self::S,
                'origin_school' => self::P,
                'destination_school' => self::P,
                'note' => self::S,
                'recorded_by_id' => self::I,
                'lock_version' => self::I,
            ],
            // #83: alle Werte besonders schützenswert, Historie nur «changed» (Auflage 215)
            'career_measures' => $standard + [
                'learner_id' => self::I,
                'measure_type' => self::S,
                'detail' => self::S,
                'starts_on' => self::S,
                'ends_on' => self::S,
                'recorded_by_id' => self::I,
                'lock_version' => self::I,
            ],
            // #82: nur IDs und Zustellstand (Auflage 216)
            'outbox_events' => $standard + [
                'type' => self::I,
                'subject_id' => self::I,
                'payload' => self::I,
                'occurred_at' => self::I,
                'attempts' => self::I,
                'next_attempt_at' => self::I,
                'delivered_at' => self::I,
                'failed_at' => self::I,
                'last_error' => self::I,
            ],
            'email_dispatches' => $standard + [
                'transition_round_id' => self::I,
                'access_link_id' => self::I,
                'message_type' => self::I,
                'recipient_email' => self::P,
                'status' => self::I,
                'mailer' => self::I,
                'smtp_message_id' => self::I,
                'error_code' => self::I,
                'sent_at' => self::I,
            ],
            // E-Mail-Versand (#107, Baustein von eduksx/core, Auflage 285): Zugangsdaten X wie Passwörter (verschlüsselt,
            // nie ausgegeben, in der Historie nur «changed»), Adressen, Benutzer, Signatur und Server P; keine
            // organization_id (Plattform)
            'mail_connections' => [
                'id' => self::I,
                'name' => self::I,
                'provider' => self::I,
                'is_default' => self::I,
                'is_active' => self::I,
                'host' => self::P,
                'port' => self::I,
                'encryption' => self::I,
                'username' => self::P,
                'tenant_id' => self::I,
                'client_id' => self::I,
                'credentials' => self::X,
                'from_address' => self::P,
                'from_name' => self::P,
                'reply_to' => self::P,
                'signature' => self::P,
                'signature_format' => self::I,
                'verified_at' => self::I,
                // Anmeldung des Versandkontos bei Microsoft (#1071): das Refresh-Token steht in `credentials`
                'auth_method' => self::I,
                'sign_in_required_at' => self::I,
                'created_at' => self::I,
                'created_by_id' => self::I,
                'updated_at' => self::I,
                'updated_by_id' => self::I,
                'lock_version' => self::I,
            ],
            // Prüfquittung Klassen und Lehrpersonen je Gemeinde (#112): nur IDs und Zeitpunkt
            'transition_municipality_reviews' => $standard + [
                'transition_round_id' => self::I,
                'sending_municipality_id' => self::I,
                'reviewed_at' => self::I,
                'reviewed_by_id' => self::I,
                // Prüfsumme über Klassen-IDs, Klassennamen und Lehrpersonen-IDs (keine Personendaten im Klartext)
                'classes_signature' => self::I,
                // Prüfstand (#690, Auflage 1890): Klassennamen, IDs und Prüfwerte zu Name und Adresse, nie in der Historie
                'classes_snapshot' => self::X,
                'lock_version' => self::I,
            ],
            // Planung zweites Übertrittsgespräch (#114): Termin verrät die Uneinigkeit der Eltern (S)
            'second_talk_plans' => $standard + [
                'transition_student_id' => self::I,
                'secondary_teacher_name' => self::P,
                'secondary_teacher_email' => self::P,
                'scheduled_at' => self::S,
                'place' => self::P,
                'notified_at' => self::I,
                'notified_version' => self::I,
                // Termin von der Klassenlehrperson eingetragen (#215, Auflage 680)
                'scheduled_by_teacher' => self::I,
                'secondary_notified_at' => self::I,
                'lock_version' => self::I,
            ],
            // Betriebsvertrag (#1061, Auflage 2661): verschlüsselt, in der Historie nur «changed»
            'operating_contracts' => $standard + [
                'providers' => self::I,
                'details' => self::S,
                'ends_on' => self::I,
                'lock_version' => self::I,
            ],
            // Vorabkontrolle (#1070, Auflage 2670)
            'prior_checks' => $standard + [
                'details' => self::S,
                'preparation_started_on' => self::I,
                'lock_version' => self::I,
            ],
            'operating_contract_people' => $standard + [
                'task' => self::I,
                'name' => self::S,
                'phone' => self::S,
            ],
            // Lehrpersonen der Sek für Zweitgespräche (#216, Auflagen 681, 682): Name und Adresse nur «changed» in der
            // Historie, HMAC nie
            'second_talk_teachers' => $standard + [
                'transition_round_id' => self::I,
                'name' => self::S,
                'email' => self::S,
                'email_hash' => self::X,
                // Telefon (verschlüsselt) und Erreichbarkeit (#222, Auflage 704): Personendaten, Historie nur «changed»
                'phone' => self::P,
                'availability' => self::P,
                // Angaben für die Zuteilung (#702, Auflage 1912)
                'secondary_school_house_id' => self::P,
                'divisions' => self::P,
                'takes_first_class' => self::P,
                'joins_location_talks' => self::P,
                'lock_version' => self::I,
            ],
            // Anfrage Zweitgespräch (#229, Auflage 715): verrät die Uneinigkeit der Eltern, Nachricht S, Historie nur «changed»
            'second_talk_requests' => $standard + [
                'transition_round_id' => self::I,
                'transition_student_id' => self::I,
                'message' => self::S,
                'requested_at' => self::S,
                'notified_at' => self::I,
                'done_at' => self::I,
                'lock_version' => self::I,
            ],
            // Termin des Zuteilungsgesprächs ZE1 (#198): Personendaten (P), verrät keine Uneinigkeit wie der ZE2-Termin
            'conversation_appointments' => $standard + [
                'transition_student_id' => self::I,
                'scheduled_at' => self::P,
                'duration_minutes' => self::P,
                'place' => self::P,
                'waiver_lifted' => self::P,
                // wer gebucht bzw. vereinbart hat (#1074): bei geschützten Kontaktangaben entscheidend, Historie nur «changed»
                'booked_by_guardian_id' => self::S,
                'agreed_with_guardian_id' => self::S,
                'restricted' => self::S,
                'lock_version' => self::I,
            ],
            // Anhörung vor der Schulpflege (#203, U45): der Termin verrät das Verfahren vor der Schulpflege (S),
            // Historie nur «changed»
            'board_hearings' => $standard + [
                'transition_student_id' => self::I,
                'scheduled_at' => self::S,
                'place' => self::P,
                'school_head_name' => self::P,
                'school_head_email' => self::P,
                'secondary_teacher_name' => self::P,
                'secondary_teacher_email' => self::P,
                'notified_at' => self::I,
                'notified_version' => self::I,
                'lock_version' => self::I,
            ],
            // Vermerk «Eltern wünschen Mail» (#205, Z6): ein Vermerk zum ZE2 verrät die Uneinigkeit der Eltern (S),
            // Historie nur «changed»; kein Passwort, keine Adresse
            'parent_mail_requests' => $standard + [
                'transition_student_id' => self::I,
                'document' => self::S,
                'requested_at' => self::P,
                'transition_teacher_id' => self::I,
                'last_sent_at' => self::P,
            ],
            // Zuteilungswünsche (#115, #204): Wunsch kann andere Kinder nennen, Grund S (Auflage 265); Wunschziel, Schulhaus
            // und Lehrperson P (Daten über Dritte, Historie ohne Werte, Auflagen 640, 645)
            // Elternzugang (#224, Paket E1, U55): nur Hashes (X) und Zeitpunkte; die Zeitpunkte verraten, ob und wann
            // Eltern den Zugang nutzen (P), Historie nur «changed»; keine Adresse, kein Link, kein Code
            'parent_accesses' => $standard + [
                'transition_student_id' => self::I,
                'transition_guardian_id' => self::I,
                'guest_access_id' => self::I,
                'code_expires_at' => self::I,
                'email_hash' => self::X,
                'email_confirmed_at' => self::P,
                'confirm_token_hash' => self::X,
                'confirm_expires_at' => self::I,
                'confirm_sent_at' => self::P,
                'link_token_hash' => self::X,
                'link_expires_at' => self::I,
                'link_sent_at' => self::P,
                'code_hash' => self::X,
                'code_issued_at' => self::P,
                'code_issued_by_office_at' => self::P,
                'failed_attempts' => self::I,
                'locked_at' => self::I,
                'revoked_at' => self::I,
                'last_used_at' => self::P,
                'session_version' => self::I,
                'no_access_at' => self::S,
                'personal_data_confirmed_at' => self::P,
                'confirmed_areas' => self::P,
                'contact_shared_at' => self::P,
                'invited_at' => self::P,
                'invited_for' => self::P,
                'class_announced_at' => self::P,
                'talk_mail_at' => self::P,
                'talk_mail_for' => self::P,
                // Terminbestätigung mit ICS (#292 L6): nur Zeitpunkte
                'appointment_mail_at' => self::P,
                'appointment_mail_for' => self::P,
                'appointment_mail_key' => self::I,
                // Einmalcode je Anmeldung (#322, RO21 b): nur Hashes und Ablauf, höchstens 10 Minuten gültig
                'otp_hash' => self::X,
                'otp_challenge_hash' => self::X,
                'otp_expires_at' => self::I,
                'otp_attempts' => self::I,
                // Anmeldung ohne Brief (#745): Angaben der Person gegenüber der Klassenlehrperson, darum Personendaten
                'login_mode' => self::P,
                'login_mode_confirmed_at' => self::P,
                'login_mode_reset_at' => self::P,
                'lock_version' => self::I,
            ],
            // Gesprächsfenster (#227, Paket E4): ohne Kindbezug intern; die Buchung verbindet Fenster und Termin (I)
            'conversation_slots' => $standard + [
                'transition_class_id' => self::I,
                'starts_at' => self::I,
                'duration_minutes' => self::I,
                'place' => self::I,
                'released_at' => self::I,
                // zufällige UUID der Serie, ohne Personenbezug (#680, Auflage 1854)
                'series_id' => self::I,
                'lock_version' => self::I,
            ],
            'conversation_slot_bookings' => $standard + [
                'conversation_slot_id' => self::I,
                'conversation_appointment_id' => self::I,
                'by_teacher' => self::I,
            ],
            // Vorinformation der Eltern (#228, Paket E5): Antwort verschlüsselt (S, Historie nur «changed»); Zeitpunkte P
            'parent_preliminary_responses' => $standard + [
                'transition_round_id' => self::I,
                'transition_student_id' => self::I,
                'parent_access_id' => self::I,
                'response' => self::S,
                'lock_version' => self::I,
            ],
            // Gelieferter Stand der Primarschulgemeinde (#1031): Inhalt verschlüsselt (S), ohne Historie
            'delivered_students' => $standard + [
                'municipality_delivery_id' => self::I,
                'transition_student_id' => self::I,
                'payload' => self::S,
                'protected_payload' => self::S,
            ],
            // Freigaben je Lieferung für die geschützten Angaben darin (#1031): nur Kennungen, Gruppen und Geschäftsnummer, ohne Historie
            'delivery_review_grants' => $standard + [
                'user_id' => self::I,
                'municipality_delivery_id' => self::I,
                'groups' => self::I,
                'mandate_reference' => self::I,
                'requested_by_id' => self::I,
                'status' => self::I,
                'decided_by_id' => self::I,
                'decided_at' => self::I,
                'expires_at' => self::I,
                'ended_at' => self::I,
                'main_assignment_id' => self::I,
                'base_assignment_id' => self::I,
                'assignment_id' => self::I,
                'end_reason' => self::I,
                'lock_version' => self::I,
            ],
            // Eingaben ohne Brief bis zur Bestätigung (#1046): Inhalt verschlüsselt (S), ohne Historie
            'parent_pending_submissions' => $standard + [
                'transition_round_id' => self::I,
                'transition_student_id' => self::I,
                'parent_access_id' => self::I,
                'kind' => self::P,
                'subject' => self::P,
                'payload' => self::S,
                'received_at' => self::P,
            ],
            // Provisorische Zuteilung der KLP (#288, Paket L2, Auflage 1101): Abteilung und Stufen verschlüsselt (S, Historie
            // nur «changed»)
            'provisional_placements' => $standard + [
                'transition_round_id' => self::I,
                'transition_student_id' => self::I,
                'division' => self::S,
                'levels' => self::S,
                'lock_version' => self::I,
            ],
            // Elterninfo der Klasse (#291 L5, Auflagen 1120–1122): Freitext der KLP verschlüsselt (S, Historie nur «changed»)
            'class_parent_infos' => $standard + [
                'transition_round_id' => self::I,
                'transition_class_id' => self::I,
                'subject' => self::S,
                'intro' => self::S,
                'provisional_released_at' => self::I,
                'lock_version' => self::I,
            ],
            // Verzicht der Eltern auf einen Gesprächstermin (#294 L8, Auflage 1132): Zeitpunkt und Person (#1074)
            'conversation_waivers' => $standard + [
                'transition_round_id' => self::I,
                'transition_student_id' => self::I,
                'waived_at' => self::P,
                'transition_guardian_id' => self::S,
                'restricted' => self::S,
                'lifted_at' => self::P,
            ],
            // Einladung einer zweiten Person (#846): Person, Link-Hash und Code S (Historie nur «changed»), Zähler und Verweise intern
            'parent_person_invitations' => $standard + [
                'transition_round_id' => self::I,
                'transition_student_id' => self::I,
                'parent_access_id' => self::I,
                'status' => self::I,
                'person' => self::S,
                'token_hash' => self::S,
                'code' => self::S,
                'failed_attempts' => self::I,
                'code_mails' => self::I,
                'expires_at' => self::P,
                'closed_at' => self::P,
            ],
            // Meldungen der Eltern (#225, Paket E2): gemeldeter Wert verschlüsselt (S, Historie nur «changed»), Ziel und Feld
            // intern; Zeitpunkte P (verraten, wann Eltern gemeldet haben)
            'parent_report_items' => $standard + [
                'transition_round_id' => self::I,
                'transition_student_id' => self::I,
                'transition_guardian_id' => self::I,
                'parent_access_id' => self::I,
                'target' => self::I,
                'field' => self::I,
                'new_value' => self::S,
                'without_letter' => self::I,
                'status' => self::I,
                'decided_at' => self::P,
                'decided_by_id' => self::I,
                'lock_version' => self::I,
            ],
            'placement_wishes' => $standard + [
                'transition_student_id' => self::I,
                'transition_round_id' => self::I,
                'kind' => self::P,
                'content' => self::P,
                'secondary_school_house_id' => self::P,
                'target_student_id' => self::P,
                'teacher_name' => self::P,
                'named_person' => self::P,
                'reason_code' => self::P,
                // Freitext der Eltern (#746): kann besondere Angaben enthalten
                'reason_note' => self::S,
                'submitted_by_guardian_id' => self::I,
                'source' => self::I,
                'received_on' => self::P,
                'outcome' => self::P,
                'outcome_reason' => self::S,
                'created_by_id' => self::I,
                'lock_version' => self::I,
            ],
            // Klasseneinteilung (#31, Auflage 531): Schulhäuser und Klassen der Sek sind Stammdaten der Schule (I); die
            // Abteilung einer Klasse P (verrät mit der Einteilung die Abteilung der Kinder, Anzeige nur mit
            // read_sensitive, Auflage 524), Historie nur «changed»
            'secondary_school_houses' => $standard + [
                'name' => self::I,
                'name_key' => self::I,
                'color' => self::I,
                'sort_order' => self::I,
                'archived_at' => self::I,
                'platform_id' => self::I,
                'lock_version' => self::I,
            ],
            // Kalenderabo des Terminplans (#667): nur der Prüfwert der Adresse
            'calendar_subscriptions' => $standard + [
                'user_id' => self::I,
                'token_hash' => self::X,
                'last_seen_on' => self::I,
            ],
            // Kalenderabo der Klassenlehrperson (#677): nur der Prüfwert der Adresse
            'teacher_calendar_subscriptions' => $standard + [
                'access_link_id' => self::I,
                'token_hash' => self::X,
            ],
            // Schulleitung je Sek-Schulhaus (#221, Auflage 700): Bezug Konto ↔ Schulhaus, dienstlich (I)
            'secondary_school_house_heads' => $standard + [
                'secondary_school_house_id' => self::I,
                'user_id' => self::I,
            ],
            // Regel Primarschulhaus → Sek-Schulhaus (#223, Auflage 708): keine Personendaten
            'secondary_house_rules' => $standard + [
                'transition_round_id' => self::I,
                'sending_school_id' => self::I,
                'secondary_school_house_id' => self::I,
            ],
            'secondary_classes' => $standard + [
                'transition_round_id' => self::I,
                'secondary_school_house_id' => self::I,
                'name' => self::I,
                'name_key' => self::I,
                'division' => self::P,
                'teacher_name' => self::P,
                'capacity' => self::I,
                'sort_order' => self::I,
                'platform_id' => self::I,
                'lock_version' => self::I,
            ],
            // Einteilung je Kind: Schulhaus und Klasse eines Kindes sind Personendaten (P), die Abteilung beim Einteilen
            // besonders schützenswert (S, verschlüsselt)
            'secondary_class_assignments' => $standard + [
                'transition_round_id' => self::I,
                'transition_student_id' => self::I,
                'secondary_school_house_id' => self::P,
                'secondary_class_id' => self::P,
                'division_at_assignment' => self::S,
                'assigned_at' => self::I,
                'assigned_by_id' => self::I,
                'changed_after_completion_at' => self::P,
                'lock_version' => self::I,
            ],
            // Varianten der Klasseneinteilung (#757, Auflage 2064): Entwürfe, je Kind Schulhaus oder Klasse (P)
            'class_assignment_variants' => $standard + [
                'transition_round_id' => self::I,
                'label' => self::I,
                'origin' => self::I,
                'created_by_id' => self::I,
                'secondary_school_house_id' => self::I,
                'left_count' => self::I,
                'lock_version' => self::I,
            ],
            'class_assignment_variant_places' => $standard + [
                'transition_round_id' => self::I,
                'class_assignment_variant_id' => self::I,
                'transition_student_id' => self::I,
                'secondary_school_house_id' => self::P,
                'secondary_class_id' => self::P,
            ],
            // Dokumentcodes (#199, Auflagen 614–618): Code verschlüsselt, Suche und Stand nur als HMAC
            'document_codes' => $standard + [
                'transition_student_id' => self::I,
                'document' => self::I,
                'state_hash' => self::I,
                'code' => self::P,
                'code_hash' => self::X,
                'may_show_social_security_number' => self::I,
                'form_template_id' => self::I,
                'round_legal_basis_id' => self::I,
                'signed_at' => self::I,
            ],
            // Rechtsgrundlagen (#832, Auflage 2443): Gesetzestext, keine Personendaten vorgesehen
            'legal_bases' => $standard + [
                'label' => self::I,
                'content' => self::I,
                'checked_on' => self::I,
                'lock_version' => self::I,
                'created_by_id' => self::P,
                'updated_by_id' => self::P,
            ],
            'round_legal_bases' => $standard + [
                'transition_round_id' => self::I,
                'source' => self::I,
                'edition' => self::I,
                'label' => self::I,
                'content' => self::I,
                'checked_on' => self::I,
                'valid_from' => self::I,
                'released_by_id' => self::P,
                'released_at' => self::I,
            ],
            // Fassungen der Übertrittsformulare (#933, Auflage 2338): leere Formulare, keine Personendaten vorgesehen. content als
            // «sensitive», damit die Historie das PDF nie übernimmt
            'form_templates' => $standard + [
                'document' => self::I,
                'version' => self::I,
                'released_at' => self::I,
                'withdrawn_at' => self::I,
                'content' => self::S,
                'sha256' => self::I,
                'layout' => self::I,
                'edition' => self::I,
                'adapted' => self::I,
                'lock_version' => self::I,
            ],
            // Logos der Sekundarschule (#578, #812): das für Briefe öffentlich, keine Personendaten. content als «sensitive» nur, damit die
            // Historie das Bild nie übernimmt, sondern «changed»
            'school_logos' => $standard + [
                'purpose' => self::I,
                'placement' => self::I,
                'mime' => self::I,
                'width' => self::I,
                'height' => self::I,
                'sha256' => self::I,
                'content' => self::S,
            ],
            // Eigene Titelbilder (#932): keine erkennbaren Personen; content wie beim Logo, name ist Freitext
            'title_images' => $standard + [
                'name' => self::P,
                'mime' => self::I,
                'width' => self::I,
                'height' => self::I,
                'sha256' => self::I,
                'content' => self::S,
                'animated' => self::I,
            ],
            // Logos einer Primarschulgemeinde (#812): keine Personendaten; content wie beim Logo der Schule
            'sending_municipality_logos' => $standard + [
                'sending_municipality_id' => self::I,
                'purpose' => self::I,
                'placement' => self::I,
                'mime' => self::I,
                'width' => self::I,
                'height' => self::I,
                'sha256' => self::I,
                'content' => self::S,
            ],
            // Bild einer Primarschulgemeinde (#621): keine erkennbaren Personen; content wie beim Logo
            'sending_municipality_images' => $standard + [
                'sending_municipality_id' => self::I,
                'mime' => self::I,
                'width' => self::I,
                'height' => self::I,
                'sha256' => self::I,
                'content' => self::S,
            ],
            // Bild eines Schulhauses der Sekundarschule (#720): keine erkennbaren Personen; content wie beim Logo
            'secondary_school_house_images' => $standard + [
                'secondary_school_house_id' => self::I,
                'mime' => self::I,
                'width' => self::I,
                'height' => self::I,
                'sha256' => self::I,
                'content' => self::S,
            ],
            // Bestätigungen der Schule und der Schulpflege (#780, Auflage 2179): Funktion statt Name; die Grundlage ist Freitext
            'school_approvals' => $standard + [
                'subject' => self::I,
                'scope' => self::I,
                'approved_by' => self::I,
                'approved_on' => self::I,
                'reference' => self::P,
                'text_hash' => self::I,
                'recorded_by_id' => self::I,
                'withdrawn_at' => self::I,
                'withdrawn_by_id' => self::I,
            ],
            // Eigene Korrespondenzvorlagen und Fassungen (#640, #642, Auflagen 1754, 1756): Freitext, kann entgegen dem Hinweis
            // Namen enthalten; die Historie hält nur «changed» fest
            'letter_templates' => $standard + ['label' => self::P, 'recipients' => self::P, 'body' => self::P],
            'document_template_versions' => ['id' => self::I, 'organization_id' => self::I, 'created_at' => self::I, 'template_key' => self::I, 'letter_template_id' => self::I, 'body' => self::P],
            // Grundlage der Anpassungen (#960): nur Texte und Werte von EduKSX
            'standard_bases' => $standard + ['kind' => self::I, 'item_key' => self::I, 'base_sha256' => self::I, 'base_value' => self::I, 'seen_sha256' => self::I],
            // Eildatei von EduKSX (#969): nur Texte, Werte und leere Formulare von EduKSX
            'standard_packages' => ['id' => self::I, 'version' => self::I, 'key_id' => self::I, 'manifest' => self::I, 'signature' => self::I, 'created_at' => self::I, 'updated_at' => self::I],
            'standard_package_items' => ['id' => self::I, 'standard_package_id' => self::I, 'item_key' => self::I, 'content' => self::I],
            // Scans unterschriebener Blätter (#231, Auflagen 770–779): PDF verschlüsselt (Rückseite mit dem K4-Schlüssel)
            'paper_scans' => $standard + [
                'transition_student_id' => self::I,
                'document' => self::I,
                'document_code_id' => self::I,
                'key_ref' => self::I,
                'content' => self::S,
                'sha256' => self::I,
                'size_bytes' => self::I,
                'pages' => self::I,
                'may_show_social_security_number' => self::I,
                'keep_replaced' => self::I,
                'uploaded_by_id' => self::I,
                'delete_after' => self::I,
            ],
            // Unterschriebene Blätter im Original, geltend und ersetzt (#833): PDF verschlüsselt wie paper_scans
            'signed_originals' => $standard + [
                'transition_student_id' => self::I,
                'document' => self::I,
                'source' => self::I,
                'version' => self::I,
                'key_ref' => self::I,
                'content' => self::S,
                'sha256' => self::I,
                'size_bytes' => self::I,
                'document_code_id' => self::I,
                'signed_at' => self::P,
                'superseded_at' => self::I,
                'transferred_at' => self::I,
                'delete_after' => self::I,
            ],
            // Unterschrift vor Ort (#201, Auflagen 606–608): Bild und eingetippter Name besonders schützenswert (S,
            // verschlüsselt, Rückseite mit dem K4-Schlüssel); Historie nur «changed»
            'onsite_signatures' => $standard + [
                'transition_student_id' => self::I,
                'document' => self::I,
                'signer_role' => self::I,
                'image' => self::S,
                'typed_name' => self::S,
                'signed_at' => self::P,
                'keep_sheet' => self::I,
                'lock_version' => self::I,
            ],
            // Schullaufbahn (#31, K8): Zuteilung mit Zeitraum, ohne Abteilung (Auflage 534)
            'career_class_assignments' => $standard + [
                'learner_id' => self::I,
                'school_year_start' => self::P,
                'starts_on' => self::P,
                'ends_on' => self::P,
                'secondary_school_house_id' => self::P,
                'school_house_name' => self::P,
                'class_name' => self::P,
                'recorded_by_id' => self::I,
                'lock_version' => self::I,
            ],
        ];
    }
}
