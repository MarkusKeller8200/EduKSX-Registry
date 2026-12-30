<?php

namespace App\Transition\Legal;

use App\Transition\Form\DocumentCodes;
use App\Transition\Form\OverlayPdf;
use Illuminate\Support\Carbon;

/**
 * Setzt eine Fassung der Rechtsgrundlagen an die Stelle des Blocks auf Seite 2 von ZE1 und ZE2 (#832, U156). Hintergrund ist das
 * mitgelieferte Formular ohne den gedruckten Rechtstext (scripts/vorlagen_ohne_recht.py), damit der alte Wortlaut nirgends auslesbar bleibt. Nur für den mitgelieferten Hintergrund; ein eigenes
 * Formular der Schule trägt seinen Rechtstext selbst.
 *
 * @phpstan-import-type Content from LegalBases
 * @phpstan-import-type Layout from OverlayPdf
 * @phpstan-import-type Field from OverlayPdf
 */
final class LegalBlock
{
    public const DOCUMENTS = [DocumentCodes::FIRST_DECISION, DocumentCodes::SECOND_DECISION];

    public const PAGE = 2;

    /** Hintergrund ohne Rechtstext und Prüfsumme */
    public const BACKGROUNDS = [
        'resources/forms/v8-ze1-ohne-recht.pdf' => '545f5b26e5ca363c22e8460b6863a9fc8c15bb1a31ec356b36b9308c4b25bc2a',
        'resources/forms/v8-ze2-ohne-recht.pdf' => 'b8492460803dd6aef7dd44030dd7b26750c422524cefdb1c413de01392b78914',
    ];

    public const TOO_LONG = 'Der Text hat auf dem Formular keinen Platz. Bitte kürzen Sie ihn.';

    /** Bereich unter dem Titelband bis zur Linie der Fusszeile, in Millimeter */
    private const TOP = 212.2;

    private const BOTTOM = 281.4;

    private const LEFT = 10.6;

    private const WIDTH = 188.7;

    private const INDENT = 4.9;

    private const BLUE = [0, 88, 130];

    /** «3 Text», «3bis Text»; mit Punkt gehört die Zahl zum Satz («28. Juni 2027 …») */
    private const NUMBER = '/^(\d{1,2}(?:bis|ter|quater|[a-z])?)\s+(.+)$/su';

    private const SIZES = [7.5, 7.0, 6.5, 6.0];

    /**
     * Seite mit dem Block dieser Fassung.
     *
     * @param  Layout  $layout
     * @param  array<string, string|bool|null>  $values
     * @param  Content  $content
     * @return array{0: Layout, 1: array<string, string|bool|null>}
     */
    public static function apply(array $layout, array $values, array $content, Carbon $checkedOn): array
    {
        $block = self::block($content, $checkedOn) ?? throw new \RuntimeException(self::TOO_LONG);
        $layout['template'] = str_replace('.pdf', '-ohne-recht.pdf', $layout['template']);
        $layout['sha256'] = self::BACKGROUNDS[$layout['template']];
        $layout['fields'] = $block[0] + $layout['fields'];

        return [$layout, $block[1] + $values];
    }

    /** @param  Content  $content */
    public static function fits(array $content): bool
    {
        return self::block($content, Carbon::create(2026, 12, 28) ?? Carbon::now()) !== null;
    }

    /**
     * Felder und Werte in der grössten Schrift, die Platz hat; null, wenn auch die kleinste nicht reicht.
     *
     * @param  Content  $content
     * @return array{0: array<string, Field>, 1: array<string, string|bool|null>}|null
     */
    private static function block(array $content, Carbon $checkedOn): ?array
    {
        foreach (self::SIZES as $size) {
            $block = self::set($content, $checkedOn, $size);
            if ($block !== null) {
                return $block;
            }
        }

        return null;
    }

    /**
     * @param  Content  $content
     * @return array{0: array<string, Field>, 1: array<string, string|bool|null>}|null
     */
    private static function set(array $content, Carbon $checkedOn, float $size): ?array
    {
        $pdf = new OverlayPdf;
        $day = $checkedOn->copy();
        $day->locale('de');
        $font = ['font' => 'helvetica', 'style' => ''];
        /** @var array<string, Field> $fields */
        $fields = [
            'legal_checked' => ['type' => 'text', 'x' => 110, 'y' => 205.2, 'w' => 87.6, 'h' => 3.6, 'size' => 7.5, 'align' => 'R', 'color' => self::BLUE] + $font,
        ];
        $values = [
            'legal_checked' => 'Rechtsstand geprüft am '.$day->translatedFormat('j. F Y'),
        ];
        $y = self::TOP;
        $add = function (string $key, string $text, float $x, float $width, float $points, string $style, float $gap) use (&$fields, &$values, &$y, $pdf, $font): void {
            $field = ['type' => 'area', 'x' => $x, 'y' => $y, 'w' => $width, 'h' => 200.0, 'size' => $points, 'style' => $style] + $font;
            $height = $pdf->fitArea($field, $text)['height'];
            // Reserve, damit OverlayPdf den Text beim Setzen nie verkleinert oder kürzt
            $fields[$key] = ['h' => $height + 0.3] + $field;
            $values[$key] = $text;
            $y += $height + $gap;
        };
        // Einzug nach der längsten Absatznummer, damit auch «3quater» auf einer Zeile steht
        $longest = max([1, ...array_map(fn (string $text): int => preg_match(self::NUMBER, $text, $parts) === 1 ? strlen($parts[1]) : 0, array_merge(...array_column($content['laws'], 'paragraphs')))]);
        $indent = max(self::INDENT, 1.2 + $longest * 0.6 * $size * 25.4 / 72);
        foreach ($content['laws'] as $i => $law) {
            $add("legal_{$i}", $law['heading'], self::LEFT, self::WIDTH, $size + 1, 'B', 0.4);
            foreach ($law['paragraphs'] as $j => $text) {
                // Absatznummer steht am Anfang der Zeile, wie im Gesetz; ohne Nummer beginnt der Text am Rand
                if (preg_match(self::NUMBER, $text, $parts) !== 1) {
                    $add("legal_{$i}_{$j}", $text, self::LEFT, self::WIDTH, $size, '', 0.4);

                    continue;
                }
                $fields["legal_{$i}_{$j}_number"] = ['type' => 'area', 'x' => self::LEFT, 'y' => $y, 'w' => $indent, 'h' => 5.0, 'size' => $size, 'style' => 'B', 'font' => 'helvetica'];
                $values["legal_{$i}_{$j}_number"] = $parts[1];
                $add("legal_{$i}_{$j}", $parts[2], self::LEFT + $indent, self::WIDTH - $indent, $size, '', 0.4);
            }
            $y += 0.8;
        }
        if ($content['supplement'] !== '') {
            $add('legal_supplement', 'Ergänzende Rechtsgrundlagen · '.$content['supplement'], self::LEFT, self::WIDTH, $size, 'B', 0.5);
        }
        $sources = array_filter([
            $content['vsa_templates'] === '' ? '' : 'Vorlagen · '.$content['vsa_templates'],
            $content['collection'] === '' ? '' : 'Gesetzessammlung · '.$content['collection'],
        ]);
        if ($sources !== []) {
            $add('legal_sources', implode('   /   ', $sources), self::LEFT, self::WIDTH, $size, '', 0.0);
        }

        return $y <= self::BOTTOM ? [$fields, $values] : null;
    }
}
