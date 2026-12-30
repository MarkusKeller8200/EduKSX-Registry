<?php

namespace App\Transition\Form\Templates;

use App\Models\FormTemplate;
use App\Models\StandardBase;
use App\Standards\StandardPackages;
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
        // Eildatei von EduKSX zwischen zwei Updates (#969)
        $urgent = app(StandardPackages::class)->form($document);
        if ($urgent !== null) {
            $numbers[] = $urgent['edition'];
        }

        return $numbers === [] ? null : max($numbers);
    }

    /** @return Edition */
    public static function edition(string $document, int $number): array
    {
        [$background, $layout] = self::files($document, $number) ?? ['', ''];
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
        $sha256 = self::checksum($document, $latest);
        if ($sha256 === null) {
            return null;
        }
        $seen = StandardBase::query()->where('kind', StandardBase::FORM)->where('item_key', $document)->value('seen_sha256');

        return $seen !== null && hash_equals((string) $seen, $sha256) ? null : $latest;
    }

    /** @param  list<string>  $documents */
    public static function countNews(array $documents): int
    {
        return count(array_filter($documents, fn (string $document): bool => self::news($document) !== null));
    }

    /** Über die Ausgabe ist entschieden, behalten oder freigegeben: kein Hinweis mehr bis zur nächsten, auch wenn die Fassung später gelöscht wird. */
    public static function decided(string $document, int $number): void
    {
        $sha256 = $number === self::latest($document) ? self::checksum($document, $number) : null;
        if ($sha256 !== null) {
            StandardBase::query()->updateOrCreate(['kind' => StandardBase::FORM, 'item_key' => $document], ['seen_sha256' => $sha256]);
        }
    }

    /** Ohne die Stellen zu prüfen: Eine fehlerhafte Ausgabe ergibt keinen Hinweis, aber auch keine Störung der Übersicht. */
    private static function checksum(string $document, int $number): ?string
    {
        $files = self::files($document, $number);
        if ($files === null) {
            logger()->warning('Standardformular unvollständig', ['document' => $document, 'edition' => $number]);

            return null;
        }

        return hash('sha256', implode("\0", $files));
    }

    /** @return array{0: string, 1: string}|null Hintergrund und Stellen, wie veröffentlicht; die mitgelieferte Ausgabe geht der Eildatei vor */
    public static function files(string $document, int $number): ?array
    {
        $file = self::folder()."/{$document}-{$number}";
        if (is_file($file.'.pdf') && is_file($file.'.json')) {
            return [(string) file_get_contents($file.'.pdf'), (string) file_get_contents($file.'.json')];
        }
        $urgent = app(StandardPackages::class)->form($document);

        return $urgent !== null && $urgent['edition'] === $number ? [$urgent['background'], $urgent['layout']] : null;
    }

    public static function folder(): string
    {
        return (string) (config('registry.standard_forms_path') ?? resource_path('forms/standard'));
    }
}
