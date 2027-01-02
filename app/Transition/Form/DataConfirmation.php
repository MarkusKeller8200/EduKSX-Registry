<?php

namespace App\Transition\Form;

use App\Models\FormTemplate;

/**
 * Unterschrift auf dem Blatt «Personaldaten» mit AHV-Nummer (#1081, AH7, U192): Klassenlehrperson und Erziehungsberechtigte bestätigen
 * auf Papier, dass die Angaben stimmen. Eltern unterschreiben nur auf dem Blatt für ihre Person; das vollständige Blatt ist intern und
 * trägt deshalb nur das Feld der Klassenlehrperson (Auflage 2764). Das mitgelieferte Formular V8 bleibt unverändert (LIESMICH.md in resources/forms/standard):
 * Der Block kommt erst beim Ausgeben auf die freie Fläche der zweiten Seite, sonst (eigener Hintergrund oder Felder an dieser Stelle)
 * auf ein Zusatzblatt ohne Nummer und ohne Dokumentcode.
 *
 * @phpstan-import-type Layout from OverlayPdf
 * @phpstan-import-type Field from OverlayPdf
 * @phpstan-import-type Page from OverlayPdf
 */
final class DataConfirmation
{
    public const TITLE = 'Bestätigung der Angaben';

    public const TEXT = 'Ich habe die Angaben auf dem Blatt «Personaldaten» kontrolliert, auch die AHV-Nummer, soweit sie aufgeführt ist. Fehlendes und Falsches ist von Hand ergänzt oder korrigiert. Die Unterschrift bestätigt nur die Richtigkeit, sie ist keine Einwilligung.';

    public const EXTRA = 'Zusatzblatt: nicht einscannen, beim Blatt «Personaldaten» aufbewahren.';

    /** freie Fläche der zweiten Seite V8 in Millimetern, oberhalb der Fusszeile */
    public const TOP = 225.0;

    private const BOTTOM = self::TOP + 46;

    private const TOP_EXTRA = 62.0;

    private const COLUMNS = [10.6, 74.7, 138.8];

    private const INK = [61, 87, 107];

    /**
     * @param  list<Page>  $pages
     * @param  int|null  $guardian  Blatt für eine Person: nur ihr Feld
     * @return list<Page>
     */
    public static function add(array $pages, ?FormTemplate $template, ?int $guardian): array
    {
        $signers = ['Klassenlehrperson'];
        if ($guardian !== null) {
            $signers[] = 'Erziehungsberechtigte Person '.$guardian;
        }
        $last = array_key_last($pages);
        if ($last === null) {
            return $pages;
        }
        $extra = $template?->ownBackground() === true || ! self::free($pages[$last][0]);
        [$fields, $values] = self::block($signers, $extra ? self::TOP_EXTRA : self::TOP);
        if (! $extra) {
            $pages[$last][0]['fields'] += $fields;
            $pages[$last][1] += $values;

            return $pages;
        }
        $layout = $pages[$last][0];
        $names = [];
        foreach (['family_name' => 0, 'given_name' => 1, 'born_on' => 2] as $key => $column) {
            $names[$key] = ['type' => 'text', 'x' => self::COLUMNS[$column], 'y' => 50, 'w' => 60, 'h' => 4.6];
        }
        $names['confirmation_extra'] = ['type' => 'text', 'x' => self::COLUMNS[0], 'y' => 40, 'w' => 160, 'h' => 4, 'size' => 9, 'font' => 'helvetica', 'style' => 'B', 'color' => self::INK];
        $values['confirmation_extra'] = self::EXTRA;
        $page = [
            'source' => self::emptyPage(...),
            'page' => 1,
            'fields' => array_filter($layout['fields'], fn (string $key): bool => str_starts_with($key, 'header_'), ARRAY_FILTER_USE_KEY) + $names + $fields,
        ] + $layout;
        $pages[] = [$page, $values + $pages[$last][1], null, [], []];

        return $pages;
    }

    /** @param  Layout  $layout */
    private static function free(array $layout): bool
    {
        // auch Kopf, Fuss und Dokumentcode: Die Schule kann sie verschoben haben
        $spots = array_map(fn (array $field): array => [(float) $field['y'], (float) ($field['h'] ?? $field['size'] ?? 5)], array_values($layout['fields']));
        if (isset($layout['code'])) {
            $spots[] = [(float) $layout['code']['qr']['y'], (float) $layout['code']['qr']['size']];
            $spots[] = [(float) $layout['code']['text']['y'], 5.0];
        }
        foreach ($spots as [$y, $height]) {
            if ($y + $height > self::TOP && $y < self::BOTTOM) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $signers
     * @return array{0: array<string, Field>, 1: array<string, string|bool|null>}
     */
    private static function block(array $signers, float $top): array
    {
        $text = ['font' => 'helvetica', 'style' => '', 'color' => self::INK];
        $fields = [
            'confirmation_title' => ['type' => 'text', 'x' => self::COLUMNS[0], 'y' => $top, 'w' => 188.8, 'h' => 5, 'size' => 10, 'style' => 'B'] + $text,
            'confirmation_text' => ['type' => 'area', 'x' => self::COLUMNS[0], 'y' => $top + 6, 'w' => 188.8, 'h' => 9, 'size' => 8] + $text,
        ];
        $values = ['confirmation_title' => self::TITLE, 'confirmation_text' => self::TEXT];
        foreach ($signers as $i => $signer) {
            $x = self::COLUMNS[$i];
            $fields["confirmation_signer_{$i}"] = ['type' => 'text', 'x' => $x, 'y' => $top + 16, 'w' => 60.6, 'h' => 4, 'size' => 8, 'style' => 'B'] + $text;
            $fields["confirmation_line_{$i}"] = ['type' => 'line', 'x' => $x, 'y' => $top + 41, 'w' => 60.6, 'color' => self::INK];
            $fields["confirmation_caption_{$i}"] = ['type' => 'text', 'x' => $x, 'y' => $top + 42, 'w' => 60.6, 'h' => 3.5, 'size' => 7] + $text;
            $values["confirmation_signer_{$i}"] = $signer;
            $values["confirmation_line_{$i}"] = true;
            $values["confirmation_caption_{$i}"] = 'Ort, Datum, Unterschrift';
        }

        return [$fields, $values];
    }

    private static function emptyPage(): string
    {
        $pdf = new TemplatePdf('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->AddPage();

        return $pdf->Output('', 'S');
    }
}
