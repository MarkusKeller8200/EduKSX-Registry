<?php

namespace App\Documents;

use App\Mail\Templates\MailTemplates;
use App\Models\TransitionRound;

/**
 * Briefe einer Einschulung aus den Dokumentvorlagen (#579): Vorinformationen und Terminplan als Word (selbst versenden)
 * oder PDF. Jedes Mal neu, nie gespeichert; nur Termine, Ferien, Angaben der Schule und die dienstlichen Kontaktangaben
 * der zwei verantwortlichen Personen, keine Angaben zu Kindern. Fehlt eine Angabe oder hat die Vorlage offene Punkte, trägt der Brief den Vermerk «ENTWURF».
 */
final class Letters
{
    public const FORMATS = ['docx' => DocumentDocx::MIME, 'pdf' => 'application/pdf'];

    public function __construct(private readonly DocumentPdf $pdf = new DocumentPdf, private readonly DocumentDocx $docx = new DocumentDocx) {}

    /** @return array<string, string> */
    public static function values(TransitionRound $round): array
    {
        return MailTemplates::schoolValues() + LetterPlaceholders::values($round);
    }

    /** @return array{missing: list<string>, open: list<string>} */
    public static function problems(TransitionRound $round, string $key): array
    {
        $text = DocumentTemplates::text($key);

        return [
            'missing' => array_map(fn (string $name): string => DocumentTemplateCatalog::describe($name, true)[0], DocumentTemplates::missing($text, self::values($round), false)),
            'open' => DocumentTemplates::openPoints($text),
        ];
    }

    public function bytes(TransitionRound $round, string $key, string $format): string
    {
        $problems = self::problems($round, $key);

        return $this->render($key, self::values($round), $problems['missing'] !== [] || $problems['open'] !== [], $format);
    }

    /** Vorschau der gespeicherten Vorlage mit Beispielwerten, immer als Entwurf. */
    public function example(string $key): string
    {
        return $this->render($key, DocumentTemplates::exampleValues($key), true, 'pdf', example: true);
    }

    public static function filename(TransitionRound $round, string $key, string $format): string
    {
        $year = $round->school_year_start;

        return (DocumentTemplateCatalog::get($key)['file'] ?? 'Brief').'-'.$year.'-'.substr((string) ($year + 1), -2).'.'.$format;
    }

    /** @param  array<string, string>  $values */
    private function render(string $key, array $values, bool $draft, string $format, bool $example = false): string
    {
        $label = DocumentTemplateCatalog::get($key)['label'] ?? '';
        $blocks = DocumentTemplates::blocks(DocumentTemplates::text($key), $values, false);
        $footer = trim($label.' '.($values['schuljahr'] ?? ''));
        $meta = [
            'title' => $footer,
            'sender' => $values['schule'],
            'footer' => $footer,
            'draft' => $draft,
            'parties' => [],
            'logo' => $example ? null : DocumentLogo::current(),
        ];

        return $format === 'docx' ? $this->docx->render($blocks, $meta) : $this->pdf->render($blocks, $meta);
    }
}
