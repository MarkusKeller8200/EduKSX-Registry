<?php

namespace App\Transition\Process;

use App\Documents\DocumentLogo;
use App\Documents\LogoHead;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\RegistrySettings;
use App\Transition\Parents\ChildAddress;
use TCPDF;

/**
 * Kurzer Brief der Sekundarschule an die Eltern eines Kindes als PDF (A4, Fensterkuvert links): Kopf der Schule aus den
 * Einstellungen, Anschrift der Erziehungsberechtigten mit Adresse des Kindes, Datum, Titel, Text, Angaben als Tabelle.
 * Das PDF wird nie gespeichert (Auflage 724); Rechte, Leseprotokoll und Voraussetzungen prüft die aufrufende Klasse.
 */
final class ParentLetter
{
    /** @param  array<string, string>  $rows */
    public static function pdf(TransitionStudent $student, string $title, string $intro, array $rows, string $closing): string
    {
        $student->loadMissing(['guardians']);
        $school = RegistrySettings::school();

        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(25, 20, 20);
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->SetCreator('EduKSX-Registry');
        $pdf->SetAuthor('');
        // erscheint im Reiter des Browsers: ohne Hinweis auf das Verfahren
        $pdf->SetTitle('Einladung zum Gespräch zum Übertritt');
        $pdf->AddPage();

        // Kopf der Schule
        $logo = DocumentLogo::current();
        LogoHead::draw($pdf, $logo, 20);
        $contact = array_filter([$school['office'], $school['street'], $school['locality'], trim($school['phone'].'  '.$school['email'])]);
        if (LogoHead::full($logo)) {
            // unter dem Band bleibt bis zum Fenster des Kuverts nur eine Zeile (#812)
            $pdf->SetFont('dejavusans', '', 7.5);
            $pdf->SetXY(25, LogoHead::band($logo) + 2);
            $pdf->Cell(0, 4, implode(' · ', [$school['name'], ...$contact]), 0, 0, 'L', false, '', 1);
        } else {
            $pdf->SetXY(25, 20);
            $pdf->SetFont('dejavusans', 'B', 11);
            $pdf->MultiCell(0, 0, $school['name'], 0, 'L');
            $pdf->SetFont('dejavusans', '', 9);
            $pdf->MultiCell(0, 0, implode("\n", $contact), 0, 'L');
        }

        $pdf->SetY(50);
        $pdf->SetFont('dejavusans', '', 10);
        $pdf->MultiCell(85, 0, implode("\n", self::address($student)), 0, 'L');

        $pdf->SetY(95);
        $today = now('Europe/Zurich');
        $today->locale('de');
        $pdf->MultiCell(0, 0, ($school['locality'] !== '' ? self::place($school['locality']).', ' : '').$today->isoFormat('D. MMMM YYYY'), 0, 'L');
        $pdf->Ln(8);
        $pdf->SetFont('dejavusans', 'B', 12);
        $pdf->MultiCell(0, 0, $title, 0, 'L');
        $pdf->Ln(4);
        $pdf->SetFont('dejavusans', '', 10);
        $pdf->MultiCell(0, 0, "Guten Tag\n\n".$intro, 0, 'L');
        $pdf->Ln(4);
        foreach ($rows as $label => $value) {
            $pdf->SetFont('dejavusans', 'B', 10);
            $pdf->MultiCell(62, 6, $label, 0, 'L', false, 0);
            $pdf->SetFont('dejavusans', '', 10);
            $pdf->MultiCell(0, 6, $value, 0, 'L');
        }
        $pdf->Ln(4);
        $pdf->MultiCell(0, 0, $closing."\n\nFreundliche Grüsse\n\n".$school['name'], 0, 'L');

        return (string) $pdf->Output('', 'S');
    }

    /** @return list<string> */
    private static function address(TransitionStudent $student): array
    {
        // Wer eine andere Adresse hat als das Kind, steht nicht auf dem Brief: Er verriete sonst, wo das Kind lebt (Auflage 751)
        // eingeladen sind nur Erziehungsberechtigte (#877)
        $names = $student->guardians->filter(fn (TransitionGuardian $g): bool => $g->parental())->sortBy('position')
            ->filter(fn (TransitionGuardian $g): bool => ChildAddress::visibleTo($g, $student) || trim((string) (((array) $g->details)['street_address'] ?? '')) === '')
            ->map(fn (TransitionGuardian $g): string => trim(($g->first_name ?? '').' '.$g->last_name))
            ->filter()->values()->all();

        return array_values(array_filter([
            ...($names !== [] ? $names : ['An die Eltern von', trim($student->given_name.' '.$student->family_name)]),
            $student->street_address,
            trim(($student->postal_code ?? '').' '.($student->locality ?? '')),
        ], fn (?string $line): bool => $line !== null && $line !== ''));
    }

    /** Ortsname aus «8000 Ort»: ohne Postleitzahl. */
    private static function place(string $locality): string
    {
        return trim((string) preg_replace('/^\d{4}\s+/', '', $locality));
    }
}
