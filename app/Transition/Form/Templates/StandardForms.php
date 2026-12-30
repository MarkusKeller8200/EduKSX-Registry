<?php

namespace App\Transition\Form\Templates;

use App\Models\FormTemplate;
use App\Models\StandardBase;
use App\Transition\Form\DocumentCodes;
use RuntimeException;

/**
 * Neue Ausgaben der Standardformulare (#962). Ausgabe 1 ist das mitgelieferte V8 und bleibt für immer; spätere liegen in
 * resources/forms/standard (LIESMICH dort) und gelten erst, wenn die Schule sie als Entwurf übernimmt und freigibt (Auflage 2357).
 *
 * @phpstan-import-type Placement from FormLayout
 *
 * @phpstan-type Edition array{number: int, background: string, placement: Placement, sha256: string}
 */
final class StandardForms
{
    public const DOCUMENTS = [DocumentCodes::PERSONAL_DATA, DocumentCodes::FIRST_DECISION, DocumentCodes::SECOND_DECISION, DocumentCodes::SPECIAL_NEEDS];

    /** Neuste Ausgabe nach V8, null = keine. */
    public static function latest(string $document): ?int
    {
        $numbers = array_map(fn (string $file): int => (int) preg_replace('/^.*-(\d+)\.json$/', '$1', $file), glob(self::folder()."/{$document}-*.json") ?: []);

        return $numbers === [] ? null : max($numbers);
    }

    /** @return Edition */
    public static function edition(string $document, int $number): array
    {
        $file = self::folder()."/{$document}-{$number}";
        $background = (string) file_get_contents($file.'.pdf');
        $layout = (string) file_get_contents($file.'.json');
        $placement = FormLayout::clean($document, json_decode($layout, true));
        if (! str_starts_with($background, '%PDF')) {
            throw new RuntimeException("Standardformular {$document}-{$number} fehlt oder ist beschädigt.");
        }

        return ['number' => $number, 'background' => $background, 'placement' => $placement, 'sha256' => hash('sha256', $background."\0".$layout)];
    }

    /** Neuste Ausgabe, wenn die Schule sie weder übernommen noch abgelehnt hat. */
    public static function news(string $document): ?int
    {
        $latest = self::latest($document);
        if ($latest === null || FormTemplate::query()->where('document', $document)->where('edition', '>=', $latest)->exists()) {
            return null;
        }
        $seen = StandardBase::query()->where('kind', StandardBase::FORM)->where('item_key', $document)->value('seen_sha256');

        return $seen !== null && hash_equals((string) $seen, self::edition($document, $latest)['sha256']) ? null : $latest;
    }

    /** @param  list<string>  $documents */
    public static function countNews(array $documents): int
    {
        return count(array_filter($documents, fn (string $document): bool => self::news($document) !== null));
    }

    /** Bisheriges Formular behalten: kein Hinweis mehr bis zur nächsten Ausgabe. */
    public static function keep(string $document, int $number): void
    {
        StandardBase::query()->updateOrCreate(['kind' => StandardBase::FORM, 'item_key' => $document], ['seen_sha256' => self::edition($document, $number)['sha256']]);
    }

    private static function folder(): string
    {
        return (string) config('registry.standard_forms_path', resource_path('forms/standard'));
    }
}
