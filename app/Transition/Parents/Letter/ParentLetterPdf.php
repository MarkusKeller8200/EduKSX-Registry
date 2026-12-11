<?php

namespace App\Transition\Parents\Letter;

use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\RegistrySettings;
use App\Transition\Form\OverlayPdf;
use App\Transition\Parents\Invitations\ParentInvitations;
use Illuminate\Support\Carbon;
use TCPDF;

/**
 * Brief an eine erziehungsberechtigte Person (#224 E1b, Auflagen 746, 747): TCPDF wie App\Transition\Form\FormPdf,
 * Schriften wie dort (DejaVu Sans, Code in DejaVu Sans Mono). Inhalt: Anrede, Vorname des Kindes (kein Nachname, keine
 * Klasse), Gesprächstermin falls vorhanden, Adresse der Elternseite ohne Token, Papiercode gross und gruppiert mit
 * Gültigkeit und Hinweis «nicht weitergeben», Information zu Zweck, Freiwilligkeit und Löschung.
 *
 * Ohne bestätigte Mailadresse gibt es keinen Online-Zugang (Entscheid F2): Brief ohne Code. Der Code kommt nur als
 * Argument herein und wird nirgends gespeichert (nur sein Hash, Entscheid F5). Metadaten und Dateiname ohne Namen.
 * Sammelbrief einer Klasse (#226 E3): `classBytes`, eine Seite je Brief.
 */
class ParentLetterPdf
{
    public const FILENAME = 'uebertritt-elternbrief.pdf';

    public const CLASS_FILENAME = 'uebertritt-elternbriefe-klasse.pdf';

    public const TITLE = 'Zugang Übertritt';

    private const LEFT = 25.0;

    private const WIDTH = 160.0;

    /** PDF-Bytes; $code null = Brief ohne Code (kein Online-Zugang). */
    public function bytes(TransitionStudent $student, TransitionGuardian $guardian, ?ParentAccess $access, #[\SensitiveParameter] ?string $code): string
    {
        $pdf = $this->document();
        $this->page($pdf, $student, $guardian, $access, $code);

        return $pdf->Output('', 'S');
    }

    /**
     * Sammelbrief einer Klasse (#226 E3): eine Seite je Brief, in der gegebenen Reihenfolge. Codes nur als Argument,
     * nirgends gespeichert (nur ihr Hash).
     *
     * @param  list<array{student: TransitionStudent, guardian: TransitionGuardian, access: ParentAccess|null, code: string|null}>  $letters
     */
    public function classBytes(#[\SensitiveParameter] array $letters): string
    {
        $pdf = $this->document();
        foreach ($letters as $letter) {
            $this->page($pdf, $letter['student'], $letter['guardian'], $letter['access'], $letter['code']);
        }

        return $pdf->Output('', 'S');
    }

    private function document(): TCPDF
    {
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(self::LEFT, 20, 25);
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->setCellPaddings(0, 0, 0, 0);
        $pdf->setCellHeightRatio(1.3);
        $pdf->SetCreator('EduKSX-Registry');
        $pdf->SetAuthor('');
        // Metadaten ohne Namen (wie Auflage 20)
        $pdf->SetTitle(self::TITLE);

        return $pdf;
    }

    private function page(TCPDF $pdf, TransitionStudent $student, TransitionGuardian $guardian, ?ParentAccess $access, #[\SensitiveParameter] ?string $code): void
    {
        $pdf->AddPage();

        $y = 20.0;
        $school = trim(RegistrySettings::school()['name']);
        if ($school !== '') {
            $y = $this->text($pdf, $y, $school, 9, '', 4);
        }
        $y = $this->text($pdf, $y + 6, self::TITLE, 18, 'B', 8);
        $y = $this->text($pdf, $y + 2, self::salutation($guardian), 11, '', 4);
        $child = trim($student->given_name);
        $y = $this->text($pdf, $y, 'Dieser Brief betrifft den Übertritt von '.$child.' in die Sekundarstufe.', 11, '', 6);

        $appointment = self::appointment($student);
        if ($appointment !== null) {
            $y = $this->text($pdf, $y, 'Gesprächstermin', 12, 'B', 2);
            $y = $this->text($pdf, $y, $appointment, 11, '', 6);
        }

        if ($code !== null) {
            $y = $this->text($pdf, $y, 'Ihr Zugang im Internet', 12, 'B', 2);
            $y = $this->text($pdf, $y, 'Sie erhalten von der Schule eine E-Mail mit einem persönlichen Link. Öffnen Sie den Link und geben Sie dann diesen Code ein:', 11, '', 3);
            $pdf->SetFont(OverlayPdf::CODE_FONT, '', 24);
            $pdf->MultiCell(self::WIDTH, 12, $code, 1, 'C', false, 1, self::LEFT, $y, true, 0, false, false, 12, 'M');
            $y += 16;
            $y = $this->text($pdf, $y, 'Adresse der Seite: '.url('/eltern'), 10, '', 2);
            $y = $this->text($pdf, $y, self::validity($access), 10, '', 2);
            $y = $this->text($pdf, $y, 'Bitte geben Sie diesen Code nicht weiter. Er gilt nur für Sie und nur zusammen mit dem Link aus der E-Mail. Geht der Brief verloren, erhalten Sie bei der Klassenlehrperson einen neuen Code; dieser Brief gilt dann nicht mehr.', 10, '', 6);
        } else {
            $y = $this->text($pdf, $y, 'Ohne bestätigte E-Mail-Adresse gibt es keinen Zugang im Internet. Alles Nötige besprechen Sie im Gespräch mit der Klassenlehrperson.', 11, '', 6);
        }

        $y = $this->text($pdf, $y, 'Wozu dient der Zugang?', 11, 'B', 1);
        $y = $this->text($pdf, $y, 'Sie können Angaben zum Übertritt ansehen und das Gespräch mit der Klassenlehrperson vorbereiten.', 10, '', 3);
        $y = $this->text($pdf, $y, 'Ist der Zugang freiwillig?', 11, 'B', 1);
        $y = $this->text($pdf, $y, 'Ja. Sie können alles auch im Gespräch mit der Klassenlehrperson oder auf Papier erledigen.', 10, '', 3);
        $y = $this->text($pdf, $y, 'Was wird gespeichert und wann gelöscht?', 11, 'B', 1);
        $y = $this->text($pdf, $y, 'Die Schule speichert den Code nicht, nur eine Prüfsumme. Den Zugang löscht sie spätestens mit dem Abschluss des Übertrittsverfahrens.', 10, '', 3);
        $this->text($pdf, $y, 'Bei Fragen wenden Sie sich bitte an die Klassenlehrperson.', 10, '', 0);
    }

    /** «Guten Tag Erika Elternteil» */
    public static function salutation(TransitionGuardian $guardian): string
    {
        $name = trim(($guardian->first_name ?? '').' '.$guardian->last_name);

        return $name !== '' ? 'Guten Tag '.$name : 'Guten Tag';
    }

    /** Termin des Zuteilungsgesprächs (Z3) als Text mit Ort oder null. */
    public static function appointment(TransitionStudent $student): ?string
    {
        return ParentInvitations::appointmentText($student, true);
    }

    private static function validity(?ParentAccess $access): string
    {
        $until = $access?->link_expires_at;
        if ($until instanceof Carbon && $until->isFuture()) {
            return 'Der Zugang gilt bis '.$until->copy()->setTimezone('Europe/Zurich')->format('d.m.Y').'.';
        }

        return 'Wie lange der Zugang gilt, steht in der E-Mail mit dem Link.';
    }

    /** Absatz setzen, gibt die nächste Y-Position zurück. */
    private function text(TCPDF $pdf, float $y, string $text, float $size, string $style, float $gap): float
    {
        $pdf->SetFont(OverlayPdf::FONT, $style, $size);
        $pdf->MultiCell(self::WIDTH, 0, $text, 0, 'L', false, 1, self::LEFT, $y, true);

        return $pdf->GetY() + $gap;
    }
}
