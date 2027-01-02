<?php

namespace App\Transition\Process;

use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionMeasure;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Signature\OnsiteSignatures;
use App\Signature\SignedOriginals;
use App\Transition\Form\DocumentCodes;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Preinfo\ParentPreinformation;
use App\Transition\Parents\Reports\ParentReports;
use App\Transition\Parents\Second\PersonInvitations;
use App\Transition\Parents\Slots\ConversationWaivers;
use App\Transition\Provisional\ProvisionalPlacements;
use App\Transition\Scan\PaperScans;
use App\Transition\SpecialNeeds\SpecialNeedsVersions;

/**
 * Gemeinsame Löschbausteine für Übertrittsdaten (#22): herausgelöst aus NotEnteringService (K2/K3/K5) und
 * TransitionFormService (Rückseite verwerfen, K4), Verhalten unverändert. Verwendet auch vom Lösch-Job
 * (App\Retention). Nur innerhalb einer Transaktion mit gesperrtem Kind aufrufen. Keine Protokolleinträge: das
 * Sicherheitsprotokoll schreibt der Aufrufer (der Lösch-Job ohne Kinder-IDs, Auflage 900).
 *
 * Einzeln löschen, wo ein Modell Historie führt: data_changes hält dann «deleted» bzw. «changed» ohne Werte fest
 * (RegistryDataClasses, Auflage 191).
 */
final class TransitionDataEraser
{
    /** Spalten K2/K3 am Kind (K1 bleibt: Name, Vorname, Geburtsdatum, Klasse, externe ID). */
    public const STUDENT_COLUMNS = NotEnteringService::STUDENT_COLUMNS;

    /**
     * K2 (erweiterte Personalien, Erziehungsberechtigte inkl. Notfallkontakte in details), K3 (AHV-Nummer), K5
     * (weitere und besondere Angaben der Gemeindeliste) sowie die Elternzugänge mit Meldungen und Vorinformation, die an
     * den Erziehungsberechtigten hängen. Mit $save=false setzt der Aufrufer die Spalten des Kindes selbst (gleicher
     * Speichervorgang wie bisher in NotEnteringService).
     *
     * @return array{guardians: int, details: int, parent_accesses: int, parent_reports: int, parent_preinfo: int}
     */
    public static function forgetPersonal(TransitionStudent $student, bool $save = true): array
    {
        // unterschriebene Blätter (#833) zuerst: Fielen sie erst mit den Personen, gälten sie nur als ersetzt und jedes stünde mit dem Kind im Protokoll
        SignedOriginals::logDeleted(SignedOriginals::forget($student), 'retention');
        // Meldungen der Eltern (#225, Auflage 741) vor den Zugängen, sonst bliebe die Meldung ohne Zugang stehen
        $parentReports = ParentReports::forgetStudent($student);
        // Einladungen einer zweiten Person (#846, Auflage 2220)
        PersonInvitations::forgetStudent($student);
        // Vorinformation der Eltern (#228, Auflage 743)
        $parentPreinfo = ParentPreinformation::forgetStudent($student);
        // Provisorische Zuteilung der KLP (#288, Auflage 1103)
        ProvisionalPlacements::forgetStudent($student);
        // Verzicht auf das Gespräch (#294, Auflage 1132)
        ConversationWaivers::forgetStudent($student);
        // Elternzugänge (#224, Auflage 744): ausdrücklich vor den Personen (sonst nur über den Fremdschlüssel)
        $parentAccesses = ParentAccessService::forgetStudent($student);
        $guardians = 0;
        foreach (TransitionGuardian::query()->where('transition_student_id', $student->id)->get() as $guardian) {
            // FK signature_signees.transition_guardian_id: nullOnDelete
            $guardian->delete();
            $guardians++;
        }
        // weitere Angaben der Gemeindeliste inkl. K5 (#159 Teil B)
        $details = 0;
        foreach (TransitionStudentDetail::query()->where('transition_student_id', $student->id)->get() as $detail) {
            $detail->delete();
            $details++;
        }
        self::forgetWithheld($student);
        $student->forceFill(array_fill_keys(self::STUDENT_COLUMNS, null));
        if ($save) {
            $student->save();
            self::forgetWithheld($student);
        }

        return [
            'guardians' => $guardians,
            'details' => $details,
            'parent_accesses' => $parentAccesses,
            'parent_reports' => $parentReports,
            'parent_preinfo' => $parentPreinfo,
        ];
    }

    /** Auch welche Angaben und Personen es gab, gehört zum Gelöschten (#905). */
    private static function forgetWithheld(TransitionStudent $student): void
    {
        TransitionStudent::query()->whereKey($student->id)->toBase()->update(['delivery_withheld' => null]);
        $student->delivery_withheld = null;
        $student->syncOriginalAttribute('delivery_withheld');
    }

    /**
     * K4 (Rückseite): Massnahmen, Dokumentcodes, Unterschriften vor Ort und Scans der Rückseite sowie die Spalten der
     * Rückseite und die Papierbestätigung am Formular. Das Formular wird nur befüllt, nicht gespeichert (Aufrufer).
     *
     * @return array{measures: int, document_codes: int, onsite_signatures: int, paper_scans: int, signed_originals: int}
     */
    public static function forgetSpecialNeeds(TransitionStudent $student, ?TransitionForm $form): array
    {
        $measures = 0;
        foreach (TransitionMeasure::query()->where('transition_student_id', $student->id)->get() as $measure) {
            $measure->delete();
            $measures++;
        }
        // die Fassungen der Lehrpersonen (#1044) gehören immer dazu: Aus ihnen entstünde sonst alles neu
        SpecialNeedsVersions::forget($student->id);
        $codes = DocumentCodes::forget($student, DocumentCodes::SPECIAL_NEEDS);
        $onsite = OnsiteSignatures::forget($student, DocumentCodes::SPECIAL_NEEDS);
        $scans = PaperScans::forget($student, DocumentCodes::SPECIAL_NEEDS, log: false);
        $originals = SignedOriginals::forget($student, DocumentCodes::SPECIAL_NEEDS);
        $form?->forceFill(array_fill_keys([...TransitionForm::SPECIAL_NEEDS_COLUMNS, 'paper_signature_confirmed_at'], null));

        return ['measures' => $measures, 'document_codes' => $codes, 'onsite_signatures' => $onsite, 'paper_scans' => $scans, 'signed_originals' => $originals];
    }
}
