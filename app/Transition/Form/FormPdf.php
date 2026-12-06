<?php

namespace App\Transition\Form;

use App\Models\TransitionStudent;
use App\Transition\Division;
use App\Transition\MeasureType;
use App\Transition\ParentConsent;
use App\Transition\Recommendation;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * PDF nach Formular «Übertritt Primarstufe – dreiteilige Sekundarschule» der Sek Bülach (U3, U12; Stories F1, F2) als
 * Dienst: liefert Bytes (für Download und später für die digitale Signatur, U18 ff.), nie gespeichert. Formular
 * (Seite 1 Inhalt, Seite 2 ZE2 und Unterschriften) und Rückseite (K4) sind getrennte Dokumente (Auflage 45).
 * Dateiname und Metadaten ohne Kindernamen (Auflage 20). Leseprotokoll schreibt der Aufrufer.
 *
 * Unterschriftsfelder stehen an festen Positionen (Millimeter ab der linken oberen Ecke der A4-Seite), damit sie an
 * einen Signaturdienst übergeben werden können: FORM_SIGNATURES und SPECIAL_NEEDS_SIGNATURES.
 * Nicht final: ein Test prüft mit einer Unterklasse, dass der Signaturversand ohne AHV-Nummer erzeugt (Auflage 121).
 */
class FormPdf
{
    public const MARGIN_TOP = 14;

    public const MARGIN_LEFT = 16;

    /** @var array<string, array{label: string, page: int, x: int, y: int, width: int, height: int, stage: int}> */
    public const FORM_SIGNATURES = [
        'teacher_ze1' => ['label' => 'Klassenlehrperson (Zuteilungsentscheid 1)', 'page' => 2, 'x' => 16, 'y' => 150, 'width' => 85, 'height' => 20, 'stage' => 1],
        'teacher_conversation' => ['label' => 'Klassenlehrperson (Elterngespräch)', 'page' => 2, 'x' => 109, 'y' => 150, 'width' => 85, 'height' => 20, 'stage' => 1],
        'parents_conversation' => ['label' => 'Eltern (Elterngespräch)', 'page' => 2, 'x' => 16, 'y' => 178, 'width' => 85, 'height' => 20, 'stage' => 1],
        'teacher_ze2' => ['label' => 'Klassenlehrperson (Zuteilungsentscheid 2)', 'page' => 2, 'x' => 109, 'y' => 178, 'width' => 85, 'height' => 20, 'stage' => 2],
        'secondary_teacher_ze2' => ['label' => 'Lehrperson(en) Sekundarschule', 'page' => 2, 'x' => 16, 'y' => 206, 'width' => 85, 'height' => 20, 'stage' => 2],
        'school_head_ze2' => ['label' => 'Schulleitung Primarschule', 'page' => 2, 'x' => 109, 'y' => 206, 'width' => 85, 'height' => 20, 'stage' => 2],
        'parents_ze2' => ['label' => 'Eltern (Zuteilungsentscheid 2)', 'page' => 2, 'x' => 16, 'y' => 234, 'width' => 85, 'height' => 20, 'stage' => 2],
    ];

    /** @var array<string, array{label: string, page: int, x: int, y: int, width: int, height: int}> */
    public const SPECIAL_NEEDS_SIGNATURES = [
        'teacher_special_needs' => ['label' => 'Lehrperson(en) 6. Klasse', 'page' => 2, 'x' => 16, 'y' => 150, 'width' => 85, 'height' => 20],
        'parents_completeness' => ['label' => 'Eltern: Vollständigkeit bestätigt', 'page' => 2, 'x' => 109, 'y' => 150, 'width' => 85, 'height' => 20],
        'teacher_remarks' => ['label' => 'Klassenlehrperson (Bemerkungen)', 'page' => 2, 'x' => 16, 'y' => 178, 'width' => 85, 'height' => 20],
        'parents_records_access' => ['label' => 'Eltern: Kenntnisnahme Abklärungsakten', 'page' => 2, 'x' => 109, 'y' => 178, 'width' => 85, 'height' => 20],
    ];

    /** Formular (ohne Rückseite) als PDF-Bytes. */
    public function formBytes(TransitionStudent $student, bool $withSocialSecurityNumber, bool $withPersonal = true): string
    {
        return $this->render($this->formHtml($student, $withSocialSecurityNumber, $withPersonal));
    }

    /** HTML des Formulars (für PDF und Tests); K2 nur mit $withPersonal, AHV nur mit $withSocialSecurityNumber. */
    public function formHtml(TransitionStudent $student, bool $withSocialSecurityNumber, bool $withPersonal = true): string
    {
        $student->loadMissing(['transitionClass.school.municipality', 'transitionClass.teachers', 'guardians', 'placementDecisions', 'form']);
        $decisions = $student->placementDecisions->keyBy('stage');
        $second = $decisions->get(2);

        return view('pdf.form', [
            'student' => $student,
            'ssn' => $withSocialSecurityNumber ? $student->social_security_number : null,
            // K2 (erweiterte Personalien und Eltern) nur mit transition_students.read_personal
            'personal' => $withPersonal,
            'first' => $decisions->get(1),
            'second' => $second,
            'form' => $student->form,
            'divisions' => Division::cases(),
            'agreed' => ParentConsent::Agreed->value,
            'disagreed' => ParentConsent::Disagreed->value,
            'signatures' => self::formSignatures($second !== null),
            'marginTop' => self::MARGIN_TOP,
            'marginLeft' => self::MARGIN_LEFT,
        ])->render();
    }

    /** Rückseite «Sonderpädagogische Massnahmen» (K4) als eigenes Dokument. */
    public function specialNeedsBytes(TransitionStudent $student): string
    {
        $student->loadMissing(['transitionClass.school', 'measures', 'form']);

        return $this->render(view('pdf.special-needs', [
            'student' => $student,
            'form' => $student->form,
            'measures' => $student->measures,
            'types' => MeasureType::class,
            'recommendations' => Recommendation::class,
            'signatures' => self::SPECIAL_NEEDS_SIGNATURES,
            'marginTop' => self::MARGIN_TOP,
            'marginLeft' => self::MARGIN_LEFT,
        ])->render());
    }

    /**
     * Unterschriftsfelder des Formulars; die Felder des ZE2 nur bei Nichteinigung.
     *
     * @return array<string, array{label: string, page: int, x: int, y: int, width: int, height: int, stage: int}>
     */
    public static function formSignatures(bool $withSecondStage): array
    {
        return array_filter(self::FORM_SIGNATURES, fn (array $field): bool => $withSecondStage || $field['stage'] === 1);
    }

    public function form(TransitionStudent $student, bool $withSocialSecurityNumber, bool $withPersonal = true): Response
    {
        return self::download($this->formBytes($student, $withSocialSecurityNumber, $withPersonal), 'uebertritt-formular.pdf');
    }

    public function specialNeeds(TransitionStudent $student): Response
    {
        return self::download($this->specialNeedsBytes($student), 'uebertritt-rueckseite.pdf');
    }

    /** Antwort ohne Zwischenspeicher, Dateiname ohne Kindernamen. */
    public static function download(string $bytes, string $filename): Response
    {
        return new Response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function render(string $html): string
    {
        return Pdf::setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
            ->loadHTML($html)->setPaper('a4')->output();
    }
}
