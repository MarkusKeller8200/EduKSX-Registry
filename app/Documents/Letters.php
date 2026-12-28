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

    public const INCOMPLETE = 'incomplete';

    public const DRAFT = 'draft';

    public const READY = 'ready';

    public const CUSTOMIZED = 'customized';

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

    /**
     * Stand einer Vorlage (#638): fehlende Angaben vor offenen Punkten im Text; vollständig heisst «bereit», mit eigenem
     * Text «angepasst».
     *
     * @param  array<string, string>  $values  aus `values()`
     * @param  string|null  $text  schon geladener Text einer eigenen Vorlage (Liste)
     * @return array{status: string, customized: bool, missing: list<string>, open: list<string>} `missing`: Platzhalter ohne Wert
     */
    public static function review(string $key, array $values, ?string $text = null): array
    {
        $text ??= DocumentTemplates::text($key);
        $missing = DocumentTemplates::missing($text, $values, false);
        $open = DocumentTemplates::openPoints($text);
        $customized = DocumentTemplates::customized($key);

        return [
            'status' => match (true) {
                $missing !== [] => self::INCOMPLETE,
                $open !== [] => self::DRAFT,
                $customized => self::CUSTOMIZED,
                default => self::READY,
            },
            'customized' => $customized, 'missing' => $missing, 'open' => $open,
        ];
    }

    public function bytes(TransitionRound $round, string $key, string $format): string
    {
        $problems = self::problems($round, $key);

        return $this->render($key, self::values($round), $problems['missing'] !== [] || $problems['open'] !== [], $format);
    }

    /** Vorschau der gespeicherten Vorlage mit Beispielwerten, immer als Entwurf; das Logo nur im Muster des Briefpapiers. */
    public function example(string $key, bool $logo = false): string
    {
        return $this->render($key, DocumentTemplates::exampleValues($key), true, 'pdf', example: true, logo: $logo);
    }

    public static function filename(TransitionRound $round, string $key, string $format): string
    {
        $year = $round->school_year_start;

        return (DocumentTemplateCatalog::get($key)['file'] ?? 'Brief').'-'.$year.'-'.substr((string) ($year + 1), -2).'.'.$format;
    }

    /** @param  array<string, string>  $values */
    private function render(string $key, array $values, bool $draft, string $format, bool $example = false, bool $logo = false): string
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
            'logo' => $example && ! $logo ? null : DocumentLogo::current(),
            'paper' => Letterhead::current($example ? $values : null),
        ];

        return $format === 'docx' ? $this->docx->render($blocks, $meta) : $this->pdf->render($blocks, $meta);
    }
}
