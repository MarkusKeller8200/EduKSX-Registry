<?php

namespace Tests\Feature;

use App\Transition\Handover\HandoverFields;
use App\Transition\Import\ImportFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Jede Angabe ist eingeteilt: geht immer an die neue Schule oder nur mit Ja der Eltern (#1081, UT13). */
final class HandoverFieldsTest extends TestCase
{
    use RefreshDatabase;

    /** Kennungen, Abläufe und Stände ohne Angabe zum Kind */
    private const TECHNICAL = [
        'transition_students' => [
            'transition_round_id', 'transition_class_id', 'sending_municipality_id', 'bista_missing_mask', 'delivery_fields', 'delivery_withheld', 'import_run_id',
            'social_security_number_note', 'social_security_number_noted_at', 'personal_data_reviewed_at', 'personal_data_confirmed_at', 'schooling_reviewed_at', 'platform_id',
            'escola_student_id', 'escola_link_confirmed_at', 'escola_link_confirmed_by_id', 'learner_id', 'career_transferred_at', 'contact_protected_at', 'not_entering_at', 'handover_informed_at', 'handover_refused_at', 'handover_erased_at',
            'exit_outcome', 'exit_outcome_at', 'exit_outcome_by_id',
        ],
        'transition_student_details' => ['personal', 'schooling', 'special'],
        'transition_forms' => [
            'form_paper_confirmed_at', 'submitted_at', 'reopened_at', 'reopen_reason_category', 'preliminary_talk_on', 'preliminary_talk_planned_on', 'preliminary_talk_shared_at',
            'preliminary_talk_guardian_id', 'preliminary_talk_restricted', 'talk_notice_at', 'talk_notice_for', 'reviewed_at', 'reviewed_by_id', 'review_cause', 'data_checked_at',
        ],
        'placement_decisions' => [],
        'transition_measures' => [],
    ];

    /** Zusätze, die der Import neben den Feldern der Liste schreibt (ImportApplier, ExistingStudentFiller) */
    private const TEXTS = ['personal' => ['nationality_text', 'first_language_text'], 'schooling' => [], 'special' => ['isr_text']];

    private const COMMON = ['id', 'organization_id', 'created_at', 'updated_at', 'lock_version', 'transition_student_id'];

    /** @return list<string> */
    private static function listed(string $table): array
    {
        return array_merge(...array_values(HandoverFields::ALWAYS[$table] ?? []), ...array_values(HandoverFields::WITH_CONSENT[$table] ?? []));
    }

    public function test_jede_spalte_ist_genau_einmal_eingeteilt(): void
    {
        foreach (self::TECHNICAL as $table => $technical) {
            $columns = array_values(array_diff(Schema::getColumnListing($table), self::COMMON));
            $listed = [...self::listed($table), ...$technical];
            $this->assertSame([], array_values(array_diff($columns, $listed)), $table.': neue Spalte in HandoverFields einteilen');
            $this->assertSame([], array_values(array_diff($listed, $columns)), $table.': Spalte gibt es nicht');
            $this->assertSame(count($listed), count(array_unique($listed)), $table.': doppelt');
        }
    }

    public function test_jede_weitere_angabe_der_gemeindeliste_ist_eingeteilt(): void
    {
        foreach (['personal', 'schooling', 'special'] as $group) {
            $known = [...array_values(array_filter(ImportFields::stored($group), fn (string $key): bool => ! str_starts_with($key, 'guardian'))), ...self::TEXTS[$group]];
            $listed = self::listed('transition_student_details.'.$group);
            sort($known);
            sort($listed);
            $this->assertSame($known, $listed, $group);
        }
    }

    public function test_unbekanntes_gilt_als_gesperrt(): void
    {
        $this->assertFalse(HandoverFields::needsConsent('transition_students', 'family_name'));
        $this->assertTrue(HandoverFields::needsConsent('transition_student_details', 'isr'));
        $this->assertTrue(HandoverFields::needsConsent('transition_measures', 'neu'));
        $this->assertTrue(HandoverFields::needsConsent('neu', 'neu'));
    }
}
