<?php

namespace App\Transition\SubjectAccess;

use App\Support\RegistrySettings;
use App\Transition\Form\OverlayPdf;
use TCPDF;

/**
 * Auskunft nach § 20 IDG als PDF zum Ausdrucken (#23, Entscheid U62): dieselbe Struktur wie die JSON-Datei
 * (SubjectAccessReport), TCPDF wie ParentLetterPdf. Nur Text (MultiCell), keine Bilder, kein HTML, keine Signatur und
 * kein Schutz: TCPDF schreibt so keine temporären Dateien (Auflagen 213, 953); Ausgabe nur als Zeichenkette
 * (`Output('', 'S')`). Metadaten ohne Namen (wie Auflage 20).
 */
final class SubjectAccessPdf
{
    public const TITLE = 'Auskunft nach § 20 IDG';

    private const LEFT = 20.0;

    private const WIDTH = 170.0;

    /** @param  array<string, mixed>  $report */
    public function bytes(array $report): string
    {
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(self::LEFT, 18, self::LEFT);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->setCellPaddings(0, 0, 0, 0);
        $pdf->setCellHeightRatio(1.3);
        $pdf->SetCreator('EduKSX-Registry');
        $pdf->SetAuthor('');
        $pdf->SetTitle(self::TITLE);
        $pdf->AddPage();

        $school = trim(RegistrySettings::school()['name']);
        if ($school !== '') {
            $this->text($pdf, $school, 9, '', 2);
        }
        $subject = is_array($report['subject'] ?? null) ? $report['subject'] : [];
        $this->text($pdf, self::TITLE.match ($subject['type'] ?? '') {
            'guardian' => ' – erziehungsberechtigte Person '.self::str($subject['guardian_position'] ?? ''),
            // Person nur aus der Schullaufbahn (#267)
            'learner' => ' – Schullaufbahn',
            default => ' – Kind',
        }, 16, 'B', 3);
        $requester = is_array($report['requester'] ?? null) ? (string) ($report['requester']['label'] ?? '') : '';
        $this->text($pdf, 'Geschäftsnummer: '.self::str($report['reference'] ?? '').' · erstellt am '.self::str($report['created_at'] ?? '')
            .' · gesuchstellende Person: '.$requester.' · Schema '.self::str($report['schema'] ?? ''), 9, '', 3);
        foreach (self::list($report['notices'] ?? []) as $notice) {
            $this->text($pdf, '• '.self::str($notice), 9, '', 1);
        }
        $pdf->Ln(3);

        $number = 0;
        foreach (self::list($report['categories'] ?? []) as $category) {
            if (! is_array($category)) {
                continue;
            }
            $number++;
            $this->text($pdf, $number.'. '.self::str($category['title'] ?? ''), 12, 'B', 1);
            $this->text($pdf, 'Zweck: '.self::str($category['purpose'] ?? ''), 8, '', 0);
            $this->text($pdf, 'Rechtsgrundlage: '.self::str($category['legal_basis'] ?? ''), 8, '', 0);
            $this->text($pdf, 'Löschfrist: '.self::str($category['retention'] ?? ''), 8, '', 1.5);
            if (isset($category['retention_note'])) {
                $this->text($pdf, self::str($category['retention_note']), 9, 'I', 1);
            }
            $entries = self::list($category['entries'] ?? []);
            if ($entries === []) {
                $this->text($pdf, self::str($category['status_label'] ?? ''), 10, 'I', 3);

                continue;
            }
            foreach ($entries as $entry) {
                foreach (self::list($entry) as $field) {
                    if (is_array($field)) {
                        $this->text($pdf, self::str($field['label'] ?? '').': '.self::str($field['value'] ?? ''), 10, '', 0);
                    }
                }
                $pdf->Ln(1.5);
            }
            $pdf->Ln(1.5);
        }

        $this->text($pdf, 'Empfänger ausserhalb der Registry', 12, 'B', 1);
        foreach (self::list($report['recipients'] ?? []) as $line) {
            $this->text($pdf, '• '.self::str($line), 10, '', 0.5);
        }
        $pdf->Ln(2);
        $this->text($pdf, 'Nicht enthalten', 12, 'B', 1);
        foreach (self::list($report['not_included'] ?? []) as $line) {
            $this->text($pdf, '• '.self::str($line), 10, '', 0.5);
        }

        return $pdf->Output('', 'S');
    }

    private function text(TCPDF $pdf, string $text, float $size, string $style, float $gap): void
    {
        $pdf->SetFont(OverlayPdf::FONT, $style, $size);
        $pdf->MultiCell(self::WIDTH, 0, $text, 0, 'L', false, 1, '', '', true);
        if ($gap > 0) {
            $pdf->Ln($gap);
        }
    }

    /** @return list<mixed> */
    private static function list(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
