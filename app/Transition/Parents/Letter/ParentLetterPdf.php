<?php

namespace App\Transition\Parents\Letter;

use App\Documents\DocumentLogo;
use App\Documents\LogoHead;
use App\Models\ParentAccess;
use App\Models\SendingMunicipality;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\RegistrySettings;
use App\Transition\Form\OverlayPdf;
use App\Transition\Parents\ContactProtection;
use App\Transition\Parents\Invitations\ParentInvitations;
use Illuminate\Support\Carbon;
use TCPDF;

/**
 * Brief an eine erziehungsberechtigte Person (#224 E1b, Auflagen 746, 747): TCPDF wie App\Transition\Form\FormPdf,
 * Schriften wie dort (DejaVu Sans, Code in DejaVu Sans Mono). Inhalt: Anrede, Vorname des Kindes (kein Nachname, keine
 * Klasse), Gesprächstermin falls vorhanden, Adresse der Elternseite ohne Token, Papiercode gross und gruppiert mit
 * Gültigkeit und Hinweis «nicht weitergeben», Information zu Zweck, bearbeiteten Daten, Freiwilligkeit, Löschung und
 * Auskunft.
 *
 * Ohne bestätigte Mailadresse gibt es keinen Online-Zugang (Entscheid F2): Brief ohne Code und ohne Erklärung zum
 * Zugang, nur mit dem Hinweis, wie man ihn erhält. Der Code kommt nur als
 * Argument herein und wird nirgends gespeichert (nur sein Hash, Entscheid F5). Metadaten und Dateiname ohne Namen.
 * Sammelbrief einer Klasse (#226 E3): `classBytes`, eine Seite je Brief.
 *
 * @phpstan-import-type Logo from DocumentLogo
 */
class ParentLetterPdf
{
    public const FILENAME = 'uebertritt-elternbrief.pdf';

    public const CLASS_FILENAME = 'uebertritt-elternbriefe-klasse.pdf';

    public const TITLE = 'Zugang Übertritt';

    /** Brief ohne Code: kein Online-Zugang, nur der Weg dazu (ui-designer U9) */
    public const WITHOUT_CODE = 'Möchten Sie den Zugang im Internet nutzen, geben Sie der Klassenlehrperson Ihre E-Mail-Adresse an.';

    /** Was im Zugang bearbeitet und wann es gelöscht wird (Datenschutz-Prüfung, Punkt 3) */
    public const DATA_TEXT = 'Im Zugang bearbeitet die Schule Ihre Angaben und die von Ihnen gemeldeten Korrekturen, den Gesprächstermin und Ihre Rückmeldung vor dem Gespräch (Vorinformation). Die Vorinformation hat keine rechtliche Wirkung: Massgebend ist Ihre Unterschrift auf dem Zuteilungsentscheid. Sie wird gelöscht, sobald der Zuteilungsentscheid erfasst ist. Den Code speichert die Schule nicht, nur eine Prüfsumme. Den Zugang löscht sie spätestens mit dem Abschluss des Übertrittsverfahrens.';

    /** Nur informationsberechtigte Person (#877) */
    public const READ_ONLY_TEXT = 'Sie sind informationsberechtigt: Sie sehen den Stand des Übertritts und die erfassten Angaben. Änderungen melden und Termine wählen können nur Erziehungsberechtigte.';

    public const READ_ONLY_DATA_TEXT = 'Im Zugang zeigt die Schule erfasste Angaben, Sie melden dort nichts. Den Code speichert die Schule nicht, nur eine Prüfsumme. Den Zugang löscht sie spätestens mit dem Abschluss des Übertrittsverfahrens.';

    /** Steht in der Vorschau an der Stelle des Codes */
    public const EXAMPLE_CODE = 'MUSTER';

    public const PREVIEW = 'VORSCHAU – nicht abgeben';

    private const LEFT = 25.0;

    private const WIDTH = 160.0;

    private const RIGHT = 25.0;

    /** @var array<string, Logo|null> je Schulgemeinde, für den Sammelbrief */
    private array $logos = [];

    /** Faktor für die Abstände zwischen den Absätzen */
    private float $spacing = 1.0;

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

    /**
     * Vorschau (#837): dieselben Seiten mit Vermerk und festem Muster statt eines Codes. Es entsteht kein Code (Auflage 2199).
     *
     * @param  list<array{student: TransitionStudent, guardian: TransitionGuardian, access: ParentAccess|null, with_code: bool}>  $letters
     */
    public function previewBytes(array $letters): string
    {
        $pdf = $this->document();
        foreach ($letters as $letter) {
            $this->page($pdf, $letter['student'], $letter['guardian'], $letter['access'], $letter['with_code'] ? self::EXAMPLE_CODE : null);
            $pdf->SetFont('helvetica', 'B', 11);
            $pdf->SetTextColor(160, 0, 0);
            $pdf->SetAutoPageBreak(false);
            $pdf->SetXY(self::LEFT, 285);
            $pdf->Cell(self::WIDTH, 5, self::PREVIEW, 0, 0, 'C');
            $pdf->SetTextColor(0, 0, 0);
        }

        return $pdf->Output('', 'S');
    }

    /**
     * Musterbrief einer Schulgemeinde (#907): dieselbe Seite wie in der Vorschau, mit erfundenen Angaben. Übernimmt keine Angaben von Kindern oder Eltern und
     * speichert nichts (Auflage 2275).
     */
    public function exampleBytes(SendingMunicipality $municipality): string
    {
        $student = new TransitionStudent;
        $student->forceFill(['given_name' => 'Vorname', 'sending_municipality_id' => $municipality->id]);
        $student->setRelation('conversationAppointment', null);
        $guardian = new TransitionGuardian(['first_name' => 'Vorname', 'last_name' => 'Muster']);

        return $this->previewBytes([['student' => $student, 'guardian' => $guardian, 'access' => null, 'with_code' => true]]);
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

    /**
     * Logo der Schulgemeinde, ohne eigenes das der Sekundarschule (#812). Der Name im Kopf bleibt immer der der Sekundarschule:
     * Ein Logo ändert nicht, welche Stelle der Brief als «die Schule» nennt (Auflage 2183).
     *
     * @return Logo|null
     */
    private function logo(?string $municipalityId): ?array
    {
        $key = $municipalityId ?? '';
        if (! array_key_exists($key, $this->logos)) {
            $this->logos[$key] = ($municipalityId === null ? null : DocumentLogo::ofMunicipality($municipalityId)) ?? DocumentLogo::current();
        }

        return $this->logos[$key];
    }

    private function page(TCPDF $pdf, TransitionStudent $student, TransitionGuardian $guardian, ?ParentAccess $access, #[\SensitiveParameter] ?string $code): void
    {
        $pdf->AddPage();
        $logo = $this->logo(ContactProtection::applies($student) ? null : $student->sending_municipality_id);
        LogoHead::draw($pdf, $logo, self::RIGHT);
        $band = LogoHead::band($logo);
        // unter einem Band enger und mit kleinerem unterem Rand: ein Brief bleibt eine Seite, auch im Sammelbrief
        $pdf->SetAutoPageBreak(true, $band > 0 ? 10 : 20);
        $this->spacing = $band > 0 ? 0.6 : 1.0;
        $y = max(20.0, $band + 4);
        $school = trim(RegistrySettings::school()['name']);
        if ($school !== '') {
            $y = $this->text($pdf, $y, $school, 9, '', 4);
        }
        $y = $this->text($pdf, $y + ($band > 0 ? 1 : 6), self::TITLE, 18, 'B', 8);
        $y = $this->text($pdf, $y + 2, self::salutation($guardian), 11, '', 4);
        $child = trim($student->given_name);
        $y = $this->text($pdf, $y, 'Dieser Brief betrifft den Übertritt von '.$child.' in die Sekundarstufe.', 11, '', 6);

        // nur informationsberechtigt (#877): kein Termin, keine Korrekturen
        $appointment = $guardian->parental() ? self::appointment($student, $guardian) : null;
        if ($appointment !== null) {
            $y = $this->text($pdf, $y, 'Gesprächstermin', 12, 'B', 2);
            $y = $this->text($pdf, $y, $appointment, 11, '', 6);
        }

        if ($code === null) {
            // ohne bestätigte Adresse kein Online-Zugang (F2): keine Erklärung zum Zugang, nur der Weg dazu
            $y = $this->text($pdf, $y, self::WITHOUT_CODE, 11, '', 6);
            $this->text($pdf, $y, 'Bei Fragen wenden Sie sich bitte an die Klassenlehrperson.', 10, '', 0);

            return;
        }

        $y = $this->text($pdf, $y, 'Ihr Zugang im Internet', 12, 'B', 2);
        $y = $this->text($pdf, $y, 'Sie erhalten von der Schule eine E-Mail mit einem persönlichen Link. Öffnen Sie den Link und geben Sie dann diesen Code ein:', 11, '', 3);
        $pdf->SetFont(OverlayPdf::CODE_FONT, '', 24);
        $pdf->MultiCell(self::WIDTH, 12, $code, 1, 'C', false, 1, self::LEFT, $y, true, 0, false, false, 12, 'M');
        $y += 16;
        $y = $this->text($pdf, $y, 'Adresse der Seite: '.url('/eltern'), 10, '', 2);
        $y = $this->text($pdf, $y, self::validity($access), 10, '', 2);
        $y = $this->text($pdf, $y, 'Danach senden wir Ihnen bei jeder Anmeldung einen kurzen Code per E-Mail; erst mit ihm sind Sie angemeldet. Bitte geben Sie den Code auf diesem Brief nicht weiter. Er gilt nur für Sie und nur zusammen mit dem Link aus der E-Mail. Geht der Brief verloren, erhalten Sie bei der Klassenlehrperson einen neuen Code; dieser Brief gilt dann nicht mehr.', 10, '', 6);

        // Information zum Zugang nur im Brief mit Code (Datenschutz-Prüfung, Punkt 3)
        $y = $this->text($pdf, $y, 'Wozu dient der Zugang?', 11, 'B', 1);
        $y = $this->text($pdf, $y, ! $guardian->parental() ? self::READ_ONLY_TEXT : 'Sie können die Angaben zu Ihrem Kind und zu Ihnen prüfen und Korrekturen melden, einen Termin für das Gespräch wählen und der Klassenlehrperson vor dem Gespräch eine Rückmeldung geben.', 10, '', 3);
        $y = $this->text($pdf, $y, 'Ist der Zugang freiwillig?', 11, 'B', 1);
        $y = $this->text($pdf, $y, ! $guardian->parental() ? 'Ja. Auskunft erhalten Sie auch bei der Schule.' : 'Ja. Sie können alles auch im Gespräch mit der Klassenlehrperson oder auf Papier erledigen.', 10, '', 3);
        $y = $this->text($pdf, $y, 'Was wird gespeichert und wann gelöscht?', 11, 'B', 1);
        $y = $this->text($pdf, $y, $guardian->parental() ? self::DATA_TEXT : self::READ_ONLY_DATA_TEXT, 10, '', 3);
        $this->text($pdf, $y, 'Auskunft über Ihre Daten erhalten Sie bei der Schule. Bei Fragen wenden Sie sich bitte an die Klassenlehrperson.', 10, '', 0);
    }

    /** «Guten Tag Erika Elternteil» */
    public static function salutation(TransitionGuardian $guardian): string
    {
        $name = trim(($guardian->first_name ?? '').' '.$guardian->last_name);

        return $name !== '' ? 'Guten Tag '.$name : 'Guten Tag';
    }

    /** Termin des Zuteilungsgesprächs (Z3) als Text mit Ort oder null, wie ihn diese Person sehen darf (#1074). */
    public static function appointment(TransitionStudent $student, TransitionGuardian $guardian): ?string
    {
        return ParentInvitations::appointmentText($student, $guardian, true);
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

        return $pdf->GetY() + $gap * $this->spacing;
    }
}
