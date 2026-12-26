<?php

namespace App\Documents;

/**
 * Kleine, feste Auszeichnung der Dokumentvorlagen (#585), zerlegt in Blöcke; PDF und später Word (#579) entstehen nur
 * aus den Blöcken, nie aus freiem HTML.
 *
 * - `# Titel`, `## Überschrift`
 * - `- Punkt` einer Aufzählung
 * - `**fett**`
 * - Leerzeile trennt Absätze, ein einfacher Zeilenumbruch bleibt eine neue Zeile
 * - `---` allein: neue Seite
 * - `{unterschriften}` allein: Block mit den Unterschriften (genau einmal; fehlt er, folgt er am Schluss)
 * - `[OFFEN: …]` hebt einen offenen Punkt hervor
 */
final class DocumentMarkup
{
    public const TITLE = 'title';

    public const HEADING = 'heading';

    public const PARAGRAPH = 'paragraph';

    public const ITEM = 'item';

    public const PAGE_BREAK = 'page_break';

    public const SIGNATURES = 'signatures';

    /** Offener Punkt; auch ohne Doppelpunkt oder klein geschrieben, damit keiner durchrutscht. */
    public const OPEN_PATTERN = '/\[OFFEN\b[^\]]*\]/iu';

    /** @return list<array{type: string, runs: list<array{text: string, bold: bool, open: bool}>}> */
    public static function parse(string $text): array
    {
        $blocks = [];
        $paragraph = [];
        $signed = false;
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $text)) as $line) {
            $line = trim($line);
            [$type, $content] = match (true) {
                $line === '' => [null, ''],
                $line === '---' => [self::PAGE_BREAK, ''],
                $line === '{'.DocumentTemplateCatalog::SIGNATURES.'}' => [self::SIGNATURES, ''],
                str_starts_with($line, '## ') => [self::HEADING, substr($line, 3)],
                str_starts_with($line, '# ') => [self::TITLE, substr($line, 2)],
                str_starts_with($line, '- ') => [self::ITEM, substr($line, 2)],
                default => [self::PARAGRAPH, $line],
            };
            if ($type === self::PARAGRAPH) {
                $paragraph[] = $content;

                continue;
            }
            array_push($blocks, ...self::paragraph($paragraph));
            $paragraph = [];
            if ($type === null || ($type === self::SIGNATURES && $signed)) {
                continue;
            }
            $signed = $signed || $type === self::SIGNATURES;
            $blocks[] = ['type' => $type, 'runs' => $content === '' ? [] : self::runs(trim($content))];
        }
        array_push($blocks, ...self::paragraph($paragraph));
        if (! $signed) {
            $blocks[] = ['type' => self::SIGNATURES, 'runs' => []];
        }

        return $blocks;
    }

    /**
     * @param  list<string>  $lines
     * @return list<array{type: string, runs: list<array{text: string, bold: bool, open: bool}>}>
     */
    private static function paragraph(array $lines): array
    {
        return $lines === [] ? [] : [['type' => self::PARAGRAPH, 'runs' => self::runs(implode("\n", $lines))]];
    }

    /**
     * Text in Stücke mit gleicher Auszeichnung zerlegen. Ein einzelnes `**` bleibt Text.
     *
     * @return list<array{text: string, bold: bool, open: bool}>
     */
    private static function runs(string $text): array
    {
        $runs = [];
        foreach (preg_split('/(\*\*.+?\*\*)/su', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [$text] as $part) {
            $bold = preg_match('/^\*\*(.+)\*\*$/su', $part, $match) === 1;
            $part = $bold ? $match[1] : $part;
            foreach (preg_split('/(\[OFFEN\b[^\]]*\])/iu', $part, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [$part] as $piece) {
                $runs[] = ['text' => $piece, 'bold' => $bold, 'open' => preg_match(self::OPEN_PATTERN, $piece) === 1];
            }
        }

        return $runs;
    }
}
