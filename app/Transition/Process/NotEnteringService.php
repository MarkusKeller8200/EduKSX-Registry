<?php

namespace App\Transition\Process;

use App\Career\TransitionTakeover;
use App\Escola\EscolaTransfers;
use App\Models\BoardHearing;
use App\Models\CareerClassAssignment;
use App\Models\ClassAssignmentVariantPlace;
use App\Models\ConversationAppointment;
use App\Models\EscolaTransfer;
use App\Models\PlacementDecision;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondTalkPlan;
use App\Models\SecondTalkRequest;
use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\TransitionForm;
use App\Models\TransitionMeasure;
use App\Models\TransitionStudent;
use App\Signature\OnsiteSignatures;
use App\Signature\SignatureWorkflow;
use App\Signature\SignedOriginals;
use App\Support\Organization;
use App\Transition\ClassAssignment\ClassAssignmentService;
use App\Transition\ClassAssignment\ClassAssignmentVariants;
use App\Transition\Delivery\DeliveredState;
use App\Transition\Form\DocumentCodes;
use App\Transition\Scan\PaperScans;
use App\Transition\SpecialNeeds\SpecialNeedsVersions;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Stand «nicht eintretend» (#67, KONZEPT-UEBERTRITT U31, Plan P5/P6/P9, Datenschutz-Auflagen 93, 190–194):
 *
 * - Löscht sofort und endgültig K2 (erweiterte Personalien, Erziehungsberechtigte), K3 (AHV-Nummer) und K4 (Rückseite,
 *   Massnahmen), dazu Bemerkungen, Grund des Wiederöffnens, Gespräch voraussichtliche Zuteilung, Gesprächsbemerkung
 *   und Adressen ZE2 sowie die signierten PDFs, die Planung des zweiten Gesprächs, den Anhörungstermin vor der Schulpflege (#203) und die
 *   Einteilungswünsche (#114, #115, Auflage 267) und die Klasseneinteilung samt daraus übernommener Klassenzuteilung der Schullaufbahn (#31,
 *   Auflagen 535, 542) und die Dokumentcodes der gedruckten Blätter (#199). K1 (Name, Vorname, Geburtsdatum,
 *   Klasse) bleibt bis zur ordentlichen Löschfrist (#22). Kein Grund gespeichert; die Angaben «angemeldet am Gymnasium/an einer Privatschule» werden
 *   zurückgesetzt, weil ihr Zweck entfällt und sie sonst faktisch den Grund nennen (Auflage 203).
 * - Markieren ist auch in einer abgeschlossenen Einschulung erlaubt (wie die Erfassung der Schulpflege, Plan P7):
 *   Kinder können noch nach dem Abschluss wegziehen; gesperrt ist es nur nach der Übernahme in die Schullaufbahn.
 * - Laufende digitale Unterschriften werden bei Deepsign abgebrochen, die Dokumente dort gelöscht (Job nach dem
 *   Commit, nur IDs). recall() zieht die Unterschriften innerhalb dieser Transaktion zurück; rollt sie lokal zurück,
 *   erkennt der Abgleich mit Deepsign den Stand withdrawn_remote. In Escola abgelegte Dateien werden nicht automatisch
 *   gelöscht (zweiter Faktor in Escola, E4): sie erscheinen in der Liste «Escola-Entfernung offen» (Auflage 193); die Zuordnung zu Escola wird geleert, sobald
 *   keine Datei mehr dort liegt (Auflage 190).
 * - Alles in einer Transaktion mit gesperrtem Kind; ein zweiter Aufruf löscht erneut (wiederholbar, Auflage 192).
 * - Historie (data_changes): alle gelöschten Spalten sind personenbezogen bzw. besonders schützenswert und stehen dort
 *   nur als «changed» bzw. «deleted», nie mit Wert (RegistryDataClasses, Auflage 191).
 * - Sicherheitsprotokoll student.not_entering nur mit IDs und Mengen.
 */
final class NotEnteringService
{
    /** Spalten K2/K3 am Kind (K1 bleibt: Name, Vorname, Geburtsdatum, Klasse, externe ID). */
    public const STUDENT_COLUMNS = [
        'social_security_number', 'social_security_number_note', 'social_security_number_noted_at',
        'nationality_code', 'first_language_code', 'street_address', 'postal_code', 'locality', 'phone', 'personal_data_reviewed_at',
        'personal_data_confirmed_at', 'schooling_reviewed_at',
        // Antwort der Eltern zu den weiteren Angaben (#1081): Zweck entfallen
        'handover_informed_at', 'handover_refused_at', 'handover_erased_at',
    ];

    /**
     * Spalten am Formular: Bemerkungen, Grund des Wiederöffnens, Gespräch voraussichtliche Zuteilung, Vermerk «Mit den
     * Eltern geprüft» (#193, wie personal_data_reviewed_at am Kind), dazu K4.
     */
    public const FORM_COLUMNS = [
        'remarks', 'remarks_signed_place', 'remarks_signed_on', 'reopen_reason', 'reopen_reason_category', 'preliminary_talk_on',
        'preliminary_talk_planned_on', 'preliminary_talk_shared_at', 'preliminary_talk_guardian_id', 'talk_notice_at', 'talk_notice_for',
        'data_checked_at',
    ];

    /** Spalten der Zuteilungsentscheide: Gesprächsbemerkung, Adressen für die Unterschrift ZE2 (Auflage 190). */
    public const DECISION_COLUMNS = ['conversation_remark', 'school_head_email', 'secondary_teacher_email', 'parent_division',
        // Aktennotiz zum Zweitgespräch (#325, Auflage 1234)
        'file_note',
        // Datum der durchgeführten Anhörung (#706, Auflage 1930), wie der geplante Termin (637), und Grund ohne Anhörung (#830)
        'hearing_held_on', 'hearing_absence',
        // Nachweis der Überweisung (#829, Auflage 2431): Die Frist gilt nicht mehr
        'referral_responsible', 'referral_recorded_at',
        // Anwesenheit am Gespräch (#831, Auflage 2247)
        'guardians_present',
        // Art des Gesprächs: hält auch einen Verzicht der Eltern fest (#879, Auflage 2259)
        'conversation_mode'];

    public function __construct(
        private readonly SignatureWorkflow $signatures,
    ) {}

    /**
     * Was beim Markieren geschieht, nur Zahlen (Dialog der Verwaltung).
     *
     * class_assignment: das Kind ist einem Sek-Schulhaus bzw. einer Sek-Klasse eingeteilt (nur ja/nein, ohne Namen;
     * Auflage 542). Ohne $withSpecialNeeds ohne die Rückseite (Z7, #202).
     *
     * @return array{signatures_running: int, signed_documents: int, escola_files: int, class_assignment: bool}
     */
    public function preview(TransitionStudent $student, bool $withSpecialNeeds = true): array
    {
        // ohne Recht für die Rückseite zählt sie nicht mit (Z7, #202, Auflage 632); gelöscht wird sie trotzdem
        $requests = SignatureRequest::query()->where('transition_student_id', $student->id)
            ->when(! $withSpecialNeeds, fn ($q) => $q->where('document_kind', '!=', SignatureRequest::KIND_SPECIAL_NEEDS));

        return [
            'signatures_running' => (clone $requests)->whereIn('status', SignatureRequest::WITHDRAWABLE)->count(),
            'signed_documents' => SignedDocument::query()->whereIn('signature_request_id', (clone $requests)->select('id'))->count(),
            'escola_files' => EscolaTransfer::query()->where('transition_student_id', $student->id)->removable()
                ->when(! $withSpecialNeeds, fn ($q) => $q->where('document_kind', '!=', SignatureRequest::KIND_SPECIAL_NEEDS))->count(),
            // auch ein Platz in einer Variante (#757, Auflage 2054)
            'class_assignment' => SecondaryClassAssignment::query()->where('transition_round_id', $student->transition_round_id)
                ->where('transition_student_id', $student->id)->exists()
                || ClassAssignmentVariantPlace::query()->where('transition_student_id', $student->id)->exists(),
        ];
    }

    /**
     * Kind als «nicht eintretend» markieren und K2–K5 löschen.
     *
     * @return array{already: bool, guardians: int, details: int, measures: int, second_talk_plans: int, conversation_appointments: int, board_hearings: int, wishes: int, class_assignments: int, career_class_assignments: int, document_codes: int, onsite_signatures: int, parent_mail_requests: int, parent_accesses: int, parent_reports: int, parent_preinfo: int, paper_scans: int, signed_originals: int, signatures_withdrawn: int, signatures_not_withdrawn: int, signed_documents: int, escola_files: int, deepsign_pending: int}
     *
     * @throws InvalidArgumentException mit Meldung für die Oberfläche
     * @throws StaleModel wenn Formular oder Zuteilungsentscheid gleichzeitig geändert wurde
     */
    public function mark(TransitionStudent $student): array
    {
        return DB::transaction(function () use ($student): array {
            /** @var TransitionStudent|null $fresh */
            $fresh = TransitionStudent::query()->whereKey($student->id)->lockForUpdate()->first();
            if ($fresh === null) {
                throw new InvalidArgumentException('Das Kind gibt es nicht mehr.');
            }
            if ($fresh->not_entering_at === null && $fresh->career_transferred_at !== null) {
                throw new InvalidArgumentException('Das Kind ist bereits in die Schullaufbahn übernommen. Bitte dort den Austritt erfassen.');
            }
            $already = $fresh->not_entering_at !== null;

            // Escola-Stand vor dem Löschen der signierten Dokumente
            $escolaFiles = EscolaTransfer::query()->where('transition_student_id', $fresh->id)->removable()->count();
            $recall = $this->signatures->recall($fresh);

            // Unterschriften vor Ort (#201, Auflage 608) vor den Personen: Mit ihnen fielen ihre Unterschriften ungezählt weg (#887)
            $onsiteSignatures = OnsiteSignatures::forget($fresh);
            // unterschriebene Blätter, auch ersetzte (#833, Auflage 2437)
            $signedOriginals = SignedOriginals::forget($fresh);
            // K2/K3/K5 mit Elternzugängen, Meldungen und Vorinformation (#22: gemeinsamer Baustein, Verhalten gleich);
            // Spalten des Kindes speichert der Schluss unten mit not_entering_at
            // die Kopie für die Primarschule bleibt bis zum Abschluss der Lieferung (#1031), ihr Schutz auch
            DeliveredState::keepProtection($fresh->id);
            $personal = TransitionDataEraser::forgetPersonal($fresh, save: false);
            ['guardians' => $guardians, 'details' => $details, 'parent_accesses' => $parentAccesses,
                'parent_reports' => $parentReports, 'parent_preinfo' => $parentPreinfo] = $personal;
            $measures = 0;
            foreach (TransitionMeasure::query()->where('transition_student_id', $fresh->id)->get() as $measure) {
                $measure->delete();
                $measures++;
            }
            SpecialNeedsVersions::forget($fresh->id);

            // Planung zweites Gespräch und Einteilungswünsche (#114, #115, Auflage 267); einzeln, damit die Historie
            // «deleted» ohne Werte festhält
            $plans = 0;
            foreach (SecondTalkPlan::query()->where('transition_student_id', $fresh->id)->get() as $plan) {
                $plan->delete();
                $plans++;
            }
            // Anfrage der Klassenlehrperson für ein Zweitgespräch (#229, Auflage 721)
            foreach (SecondTalkRequest::query()->where('transition_student_id', $fresh->id)->get() as $request) {
                $request->delete();
            }
            // Termin des Zuteilungsgesprächs (#198, Auflage 603)
            $appointments = 0;
            foreach (ConversationAppointment::query()->where('transition_student_id', $fresh->id)->get() as $appointment) {
                $appointment->delete();
                $appointments++;
            }
            // Anhörungstermin vor der Schulpflege (#203, U45)
            $hearings = 0;
            foreach (BoardHearing::query()->where('transition_student_id', $fresh->id)->get() as $hearing) {
                $hearing->delete();
                $hearings++;
            }
            // Zuteilungswünsche des Kindes und solche, die es als Wunschziel nennen (#204, Auflage 644)
            $wishes = PlacementWishes::deleteFor($fresh);
            // Klasseneinteilung (#31, Auflage 535): das Kind fällt aus der Einteilung heraus
            $classAssignments = 0;
            foreach (SecondaryClassAssignment::query()->where('transition_student_id', $fresh->id)->get() as $assignment) {
                $assignment->delete();
                ClassAssignmentService::logLeft($assignment);
                $classAssignments++;
            }
            ClassAssignmentVariants::forget($fresh);
            // ebenso die daraus übernommene Klassenzuteilung der Schullaufbahn (Auflage 542). Markieren nach der
            // Übernahme ist gesperrt; das greift bei einer Wiederholung bzw. bei Altbeständen mit Verknüpfung.
            $careerClassAssignments = 0;
            if ($fresh->learner_id !== null) {
                $begin = TransitionTakeover::schoolYearBegin($fresh->round)->toDateString();
                foreach (CareerClassAssignment::query()->where('learner_id', $fresh->learner_id)->whereDate('starts_on', $begin)->get() as $career) {
                    $career->delete();
                    $careerClassAssignments++;
                }
            }

            // Dokumentcodes (#199): Papier lässt sich danach nicht mehr zuordnen
            $documentCodes = DocumentCodes::forget($fresh);
            // Vermerke «Eltern wünschen Mail» (#205, Z6)
            $parentMailRequests = ParentDecisionMail::forget($fresh);
            // Scans unterschriebener Blätter (#231, Auflage 773)
            $paperScans = PaperScans::forget($fresh, log: false);

            $form = TransitionForm::query()->where('transition_student_id', $fresh->id)->first();
            if ($form !== null) {
                // Anmeldung Gymnasium/Privatschule: Zweck entfallen, sonst faktisch Grund des Nicht-Eintritts (Auflage 203)
                $form->forceFill(array_fill_keys([...self::FORM_COLUMNS, ...TransitionForm::SPECIAL_NEEDS_COLUMNS], null) + [
                    'is_registered_gymnasium' => false,
                    'is_registered_private_school' => false,
                    // Sportschule (#324, U67, Auflage 1230) wie Gymnasium/Privatschule
                    'is_registered_sport_school' => false,
                    'has_attachments' => false,
                    // Zusatzformular «erforderlich» ist K4 (Z7, #202, Auflage 632)
                    'special_needs_required' => false,
                ])->save();
            }
            foreach (PlacementDecision::query()->where('transition_student_id', $fresh->id)->get() as $decision) {
                $decision->forceFill(array_fill_keys(self::DECISION_COLUMNS, null))->save();
            }

            // Resultat nach dem Abschluss (#324, Auflage 1230): Zweck entfallen, sonst faktisch der Grund (wie Auflage 203)
            $fresh->forceFill(array_fill_keys([...self::STUDENT_COLUMNS, ...ExitOutcomes::COLUMNS], null) + [
                'not_entering_at' => $fresh->not_entering_at ?? now(),
            ])->save();
            // Zuordnung zu Escola nur, wenn dort nichts mehr liegt (sonst nach dem Entfernen über die Liste)
            EscolaTransfers::forgetLinkIfDone($fresh);

            $result = [
                'already' => $already,
                'guardians' => $guardians,
                'details' => $details,
                'measures' => $measures,
                'second_talk_plans' => $plans,
                'conversation_appointments' => $appointments,
                'board_hearings' => $hearings,
                'wishes' => $wishes,
                'class_assignments' => $classAssignments,
                'career_class_assignments' => $careerClassAssignments,
                'document_codes' => $documentCodes,
                'onsite_signatures' => $onsiteSignatures,
                'parent_mail_requests' => $parentMailRequests,
                'parent_accesses' => $parentAccesses,
                'parent_reports' => $parentReports,
                'parent_preinfo' => $parentPreinfo,
                'paper_scans' => $paperScans,
                'signed_originals' => $signedOriginals,
                'signatures_withdrawn' => $recall['withdrawn'],
                'signatures_not_withdrawn' => $recall['not_withdrawn'],
                'signed_documents' => $recall['documents'],
                'escola_files' => $escolaFiles,
                'deepsign_pending' => $recall['remote'],
            ];
            SecurityLog::record('student.not_entering', Organization::id(), [
                'student_id' => $fresh->id,
                'round_id' => $fresh->transition_round_id,
                'repeated' => $already,
            ] + array_diff_key($result, ['already' => true]));
            $student->setRawAttributes($fresh->getAttributes(), true);

            return $result;
        });
    }
}
