<?php

namespace App\Transition\Parents\Info;

use App\Documents\DocumentLogo;
use App\Documents\LogoHead;
use App\Signature\DigitalSignature;
use App\Support\Features;
use App\Support\RegistrySettings;
use App\Transition\Form\OverlayPdf;
use TCPDF;

/**
 * Elterninformation zur Unterschrift (#330, U74, Auflage 1242): ein Text für die Info-Seite /info/eltern (Abschnitt
 * «Unterschrift») und die druckbare Kurzinformation (PDF), die die Lehrperson im Gespräch abgeben kann. Einfache
 * Sprache, ohne Ortsnamen und ohne Personendaten: Name und Kontakt der Schule kommen aus den Einstellungen (#314),
 * Metadaten fest (kein Autor). Die Frist steht in der Einladung, nicht hier (eine Seite für alle Einschulungen).
 */
class SignatureInfo
{
    public const FILENAME = 'unterschrift-zuteilungsentscheid.pdf';

    public const TITLE = 'Unterschrift beim Übertritt';

    public const LEAD = 'Nach dem Übertrittsgespräch unterschreiben Sie den Zuteilungsentscheid. Damit bestätigen Sie die Zuteilung Ihres Kindes in die Sekundarschule.';

    /**
     * Abschnitte: Titel, Absätze und Aufzählung (beides optional). Die Unterschrift auf Papier gilt immer und steht
     * zuerst; ob es sie zusätzlich braucht, sagt DigitalSignature (#731); Unterschrift vor Ort und Deepsign erscheinen nur, wenn die Schule sie eingeschaltet hat (#347).
     *
     * @return list<array{title: string, paragraphs: list<string>, items: list<string>}>
     */
    public static function sections(): array
    {
        $onsite = Features::onsiteSignature();
        $deepsign = Features::deepsign();
        // genügt mindestens ein eingeschalteter Weg ohne Papier (#731)?
        $free = ($deepsign && DigitalSignature::deepsignSufficient()) || ($onsite && DigitalSignature::onsiteSufficient());
        $paper = 'Auf Papier: Sie unterschreiben einen Ausdruck. Ein Code auf dem Blatt ordnet es Ihrem Kind zu.';
        $sections = [];
        if ($onsite || $deepsign) {
            $sections[] = [
                'title' => 'So unterschreiben Sie',
                'paragraphs' => [$free
                    ? 'Die Klassenlehrperson sagt Ihnen, welcher Weg für Sie passt:'
                    : 'Sie unterschreiben immer auf Papier. Die Klassenlehrperson sagt Ihnen, ob zusätzlich ein weiterer Weg für Sie passt:'],
                'items' => array_values(array_filter([
                    $paper,
                    $onsite ? 'Vor Ort: Sie unterschreiben direkt im Gespräch auf dem Gerät der Lehrperson.' : null,
                    $deepsign ? 'Digital mit Deepsign: Sie erhalten eine E-Mail mit einem Link. Sie öffnen den Link und unterschreiben am Computer oder am Handy.' : null,
                ])),
            ];
            $sections[] = self::paper($onsite, $free);
        } else {
            $sections[] = [
                'title' => 'So unterschreiben Sie',
                'paragraphs' => [
                    'Sie unterschreiben einen Ausdruck auf Papier. Ein Code auf dem Blatt ordnet es Ihrem Kind zu.',
                    'Die Klassenlehrperson gibt Ihnen das Blatt und leitet es an die Sekundarschule weiter.',
                ],
                'items' => [],
            ];
        }
        if ($deepsign) {
            $sections[] = [
                'title' => 'Die E-Mail von Deepsign',
                'paragraphs' => [
                    'Deepsign ist ein Dienst für digitale Unterschriften. Die Sekundarschule nutzt ihn für den Übertritt. Die E-Mail kommt darum von Deepsign und nicht direkt von der Schule. Sie nennt die Sekundarschule und das Dokument, das Sie unterschreiben.',
                    'Erwarten Sie keine solche E-Mail oder sind Sie unsicher, öffnen Sie den Link nicht und fragen Sie die Klassenlehrperson.',
                ],
                'items' => [],
            ];
        }
        $sections[] = [
            'title' => 'Bis wann?',
            'paragraphs' => [($deepsign ? 'Die Frist steht in der E-Mail und in der Mitteilung der Schule.' : 'Die Frist steht in der Mitteilung der Schule.').' Bitte unterschreiben Sie rechtzeitig. Sind Sie zu zweit eingeladen, unterschreibt jede Person selbst.'],
            'items' => [],
        ];
        $sections[] = $deepsign ? [
            'title' => 'Wenn etwas nicht klappt',
            'paragraphs' => ['Melden Sie sich bei der Klassenlehrperson, zum Beispiel wenn:'],
            'items' => [
                'Sie keine E-Mail erhalten haben (bitte auch im Spam-Ordner nachsehen).',
                'der Link nicht mehr gilt oder sich nicht öffnen lässt.',
                'Ihre E-Mail-Adresse falsch ist.',
            ],
        ] : [
            'title' => 'Wenn etwas nicht klappt',
            'paragraphs' => ['Melden Sie sich bei der Klassenlehrperson, zum Beispiel wenn Sie das Blatt nicht erhalten oder verloren haben.'],
            'items' => [],
        ];

        return $sections;
    }

    /**
     * Braucht es zusätzlich das Papier (#731)?
     *
     * @return array{title: string, paragraphs: list<string>, items: list<string>}
     */
    private static function paper(bool $onsite, bool $free): array
    {
        if (! $free) {
            return [
                'title' => 'Die Unterschrift auf Papier gilt immer',
                'paragraphs' => ['Sie unterschreiben in jedem Fall einen Ausdruck auf Papier. Die Klassenlehrperson gibt Ihnen das Blatt und leitet es an die Sekundarschule weiter.'],
                'items' => [],
            ];
        }
        $partly = $onsite && ! DigitalSignature::onsiteSufficient();

        return [
            'title' => 'Digital oder auf Papier',
            'paragraphs' => [
                $partly
                    ? 'Haben Sie mit Deepsign unterschrieben, brauchen Sie kein Papier mehr. Unterschreiben Sie vor Ort auf dem Gerät, unterschreiben Sie bitte zusätzlich den Ausdruck auf Papier.'
                    : 'Haben Sie digital unterschrieben, brauchen Sie kein Papier mehr.',
                'Möchten Sie lieber auf Papier unterschreiben? Das ist immer möglich, ausser Sie verzichten auf das Gespräch. Die Klassenlehrperson gibt Ihnen das Blatt. Sie sagt Ihnen auch, falls es noch eine Unterschrift auf Papier braucht.',
            ],
            'items' => [],
        ];
    }

    /** Schluss vor dem Kontakt */
    public const CONTACT = 'Bei Fragen zum Ablauf hilft Ihnen die Sekundarschule weiter:';

    /** Kurzinformation als PDF, ohne Personendaten. */
    public function bytes(): string
    {
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(25, 20, 25);
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->setCellPaddings(0, 0, 0, 0);
        $pdf->setCellHeightRatio(1.3);
        // feste Metadaten ohne Namen (Auflage 1242)
        $pdf->SetCreator('EduKSX-Registry');
        $pdf->SetAuthor('');
        $pdf->SetTitle(self::TITLE);
        $pdf->AddPage();

        $school = RegistrySettings::schoolContact();
        $logo = DocumentLogo::current();
        LogoHead::draw($pdf, $logo, 25);
        $y = max(20.0, LogoHead::band($logo) + 4);
        if ($school['name'] !== '') {
            $y = $this->text($pdf, $y, $school['name'], 9, '', 4);
        }
        $y = $this->text($pdf, $y + 4, self::TITLE, 18, 'B', 5);
        $y = $this->text($pdf, $y, self::LEAD, 11, '', 5);
        foreach (self::sections() as $section) {
            $y = $this->text($pdf, $y, $section['title'], 12, 'B', 1.5);
            foreach ($section['paragraphs'] as $paragraph) {
                $y = $this->text($pdf, $y, $paragraph, 10.5, '', 2);
            }
            foreach ($section['items'] as $item) {
                $y = $this->text($pdf, $y, '•  '.$item, 10.5, '', 1.5);
            }
            $y += 3;
        }

        $lines = array_values(array_filter([
            $school['name'], $school['office'], $school['street'], $school['locality'], $school['phone'], $school['email'], $school['website'],
        ], fn (string $line): bool => $line !== ''));
        if ($lines !== []) {
            $y = $this->text($pdf, $y, self::CONTACT, 10.5, '', 1.5);
            $this->text($pdf, $y, implode("\n", $lines), 10.5, '', 0);
        }

        return $pdf->Output('', 'S');
    }

    /**
     * Texte für die Info-Seite.
     *
     * @return array{title: string, lead: string, sections: list<array{title: string, paragraphs: list<string>, items: list<string>}>, contact: string}
     */
    public static function props(): array
    {
        return ['title' => self::TITLE, 'lead' => self::LEAD, 'sections' => self::sections(), 'contact' => self::CONTACT];
    }

    private function text(TCPDF $pdf, float $y, string $text, float $size, string $style, float $gap): float
    {
        $pdf->SetFont(OverlayPdf::FONT, $style, $size);
        $pdf->MultiCell(160, 0, $text, 0, 'L', false, 1, 25, $y, true);

        return $pdf->GetY() + $gap;
    }
}
