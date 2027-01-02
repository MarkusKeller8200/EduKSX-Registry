<?php

namespace App\Retention;

use App\Support\Organization;
use Carbon\CarbonImmutable;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Historie gelöschter Übertrittsdaten und Datensätze der Schullaufbahn (Auflagen 128, 905, 917, 971, U58): data_changes-Zeilen, deren Datensatz es nicht
 * mehr gibt, 30 Tage nach der letzten Änderung (A: history_days_after_delete). Abgleich je Übertritts-Tabelle
 * («Waisen»), weil Löschungen über den Fremdschlüssel (CASCADE) kein «deleted» schreiben. Blöcke zu 500, nur die
 * eigene Organisation. Historie bestehender Datensätze bleibt. Gezählt: Zeilen der Historie.
 */
final class HistoryRetention
{
    /**
     * Tabellen mit Historie (Modelle mit RecordsDataChanges): Übertrittsdaten und Schullaufbahn (#256: Eintrag «deleted»
     * einer gelöschten Person sowie einzeln gelöschte Ereignisse und Massnahmen, Auflage 971).
     */
    public const TABLES = [
        'transition_rounds', 'transition_classes', 'transition_class_teachers', 'transition_teachers', 'sending_school_heads', 'operating_contract_people', 'transition_students',
        'transition_student_details', 'transition_guardians', 'transition_forms', 'transition_measures', 'transition_special_needs',
        'transition_municipality_reviews', 'transition_planning_confirmations', 'municipality_deliveries', 'placement_decisions', 'placement_wishes',
        'second_talk_plans', 'second_talk_teachers', 'second_talk_requests', 'conversation_appointments', 'conversation_slots',
        'conversation_slot_bookings', 'board_hearings', 'signature_requests', 'signature_signees', 'signed_documents',
        'onsite_signatures', 'paper_scans', 'parent_accesses', 'parent_mail_requests', 'parent_preliminary_responses',
        'provisional_placements', 'class_parent_infos', 'conversation_waivers', 'parent_report_items', 'parent_person_invitations', 'secondary_classes', 'secondary_class_assignments',
        'escola_transfers', 'access_links',
        // Konten und ihre Rollenanträge (#436, Auflage 1342)
        'users', 'role_requests',
        // Rechtsgrundlagen (#832, Auflage 2443)
        'legal_bases', 'round_legal_bases',
        // Fassungen der Übertrittsformulare (#988, Auflage 905)
        'form_templates',
        'import_runs', 'learners', 'career_events', 'career_class_assignments', 'career_measures',
    ];

    private const BLOCK = 500;

    public function process(CarbonImmutable $asOf, bool $apply): RetentionCount
    {
        $count = new RetentionCount;
        $before = $asOf->subDays(RetentionDates::int('history_days_after_delete', 30))->utc()->toDateTimeString();
        $table = DataChanges::table();
        foreach (self::TABLES as $subject) {
            try {
                $ids = DB::table($table)->where('organization_id', Organization::id())->where('subject_type', $subject)
                    ->groupBy('subject_id')->havingRaw('max(occurred_at) <= ?', [$before])->orderBy('subject_id')->pluck('subject_id');
                foreach ($ids->chunk(self::BLOCK) as $chunk) {
                    $existing = DB::table($subject)->whereIn('id', $chunk->values()->all())->pluck('id')->map(fn ($id): string => strtolower((string) $id))->all();
                    $orphans = array_values(array_filter($chunk->all(), fn ($id): bool => ! in_array(strtolower((string) $id), $existing, true)));
                    if ($orphans === []) {
                        continue;
                    }
                    $rows = DB::table($table)->where('organization_id', Organization::id())->where('subject_type', $subject)->whereIn('subject_id', $orphans);
                    $count->deleted += $apply ? $rows->delete() : $rows->count();
                }
            } catch (Throwable $e) {
                $count->failed++;
                $count->errors[class_basename($e)] = true;
            }
        }

        return $count;
    }
}
