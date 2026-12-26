<?php

namespace App\Mail\Templates;

/**
 * Kleine Auszeichnung der Mail-Vorlagen (#579): `**fett**` und `- Punkt`. Aus derselben Vorlage entstehen der reine Text
 * (ohne die Sternchen) und die Blöcke der HTML-Fassung.
 *
 * Ausgezeichnet wird nur der Text der Vorlage, nie ein eingesetzter Wert. Links entstehen nur aus den Platzhaltern, die
 * das System mit einem Link füllt (LINKS); eine Adresse in freiem Text, in der Signatur oder in einem anderen Wert bleibt
 * Text (Auflage 1203).
 *
 * @phpstan-type Run array{text: string, bold: bool, link: string|null}
 * @phpstan-type Block array{type: string, runs: list<Run>}
 */
final class MailMarkup
{
    public const PARAGRAPH = 'paragraph';

    public const ITEM = 'item';

    /** Platzhalter, deren Wert das System setzt und deren Adressen anklickbar sind. */
    public const LINKS = ['zugang', 'link'];

    /** Fett gilt nur innerhalb einer Zeile und ohne Leerzeichen innen an den Sternchen. */
    private const BOLD = '/(\*\*(?=\S)[^\n]+?(?<=\S)\*\*)/u';

    private const URL = '~(https?://[^\s<>"]*[^\s<>".,;:)])~u';

    /** Vorlage für die Textfassung: ohne die Sternchen. */
    public static function plain(string $template): string
    {
        return (string) preg_replace_callback(self::BOLD, fn (array $m): string => substr($m[1], 2, -2), $template);
    }

    /**
     * @param  array<string, string>  $values
     * @return list<Block>
     */
    public static function blocks(string $template, array $values): array
    {
        $blocks = [];
        $paragraph = [];
        // die leere Zeile am Schluss schliesst den letzten Absatz
        foreach ([...explode("\n", str_replace(["\r\n", "\r"], "\n", $template)), ''] as $line) {
            $item = str_starts_with(ltrim($line), '- ');
            if (! $item && trim($line) !== '') {
                $paragraph[] = rtrim($line);

                continue;
            }
            if ($paragraph !== []) {
                $blocks[] = ['type' => self::PARAGRAPH, 'runs' => self::runs(implode("\n", $paragraph), $values)];
                $paragraph = [];
            }
            if ($item) {
                $blocks[] = ['type' => self::ITEM, 'runs' => self::runs(substr(ltrim($line), 2), $values)];
            }
        }

        return array_values(array_filter($blocks, fn (array $block): bool => $block['runs'] !== []));
    }

    /**
     * Stücke eines Blocks mit eingesetzten Werten; Leerzeilen am Rand (leere oder mehrzeilige Werte) entfallen.
     *
     * @param  array<string, string>  $values
     * @return list<Run>
     */
    private static function runs(string $text, array $values): array
    {
        $runs = [];
        // ungerade Stellen sind die fetten Stücke; nur die Trennstelle entscheidet, wie bei der Textfassung (`plain`)
        foreach (preg_split(self::BOLD, $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $position => $part) {
            $bold = $position % 2 === 1;
            $part = $bold ? substr($part, 2, -2) : $part;
            // gerade Stellen sind Text der Vorlage, ungerade Namen von Platzhaltern
            foreach (preg_split(MailTemplates::TOKEN_PATTERN, $part, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $index => $piece) {
                foreach ($index % 2 === 0 ? [[$piece, null]] : self::value($piece, $values) as [$content, $link]) {
                    $runs[] = ['text' => $content, 'bold' => $bold, 'link' => $link];
                }
            }
        }
        // Zeilenumbrüche am Rand des Blocks entfallen, mehr als eine Leerzeile wird eine
        $last = count($runs) - 1;
        $clean = [];
        foreach ($runs as $index => $run) {
            $content = (string) preg_replace("/\n{3,}/", "\n\n", $run['text']);
            $content = $index === 0 ? ltrim($content, "\n") : $content;
            $content = $index === $last ? rtrim($content, "\n") : $content;
            if ($content !== '') {
                $clean[] = ['text' => $content, 'bold' => $run['bold'], 'link' => $run['link']];
            }
        }

        return $clean;
    }

    /**
     * Wert eines Platzhalters, bei den Link-Platzhaltern an den Adressen zerlegt.
     *
     * @param  array<string, string>  $values
     * @return list<array{0: string, 1: string|null}> Text und Ziel des Links
     */
    private static function value(string $name, array $values): array
    {
        $value = $values[$name] ?? '{'.$name.'}';
        if (! in_array($name, self::LINKS, true)) {
            return [[$value, null]];
        }
        $parts = [];
        foreach (preg_split(self::URL, $value, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $index => $part) {
            $parts[] = [$part, $index % 2 === 1 ? $part : null];
        }

        return $parts;
    }
}
