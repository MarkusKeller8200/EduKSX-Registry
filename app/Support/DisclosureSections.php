<?php

namespace App\Support;

use App\Access\AccountDisclosure;
use App\Transition\SubjectAccess\ContactDisclosure;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Gruppen einer Auskunft nach § 20 IDG zum Ausdrucken, gemeinsam für {@see AccountDisclosure} (#486) und {@see ContactDisclosure} (#1025).
 *
 * @phpstan-type Section array{key: string, title: string, purpose: string, legal_basis: string, retention: string, entries: list<list<array{label: string, value: string}>>}
 */
final class DisclosureSections
{
    /**
     * @param  array{0: string, 1: string, 2: string}  $purpose  Zweck, Grundlage, Aufbewahrung
     * @param  list<array<string, string|null>>  $entries  Bezeichnung → Wert; leere fallen weg
     * @return Section|null null ohne Angaben
     */
    public static function make(string $key, string $title, array $purpose, array $entries): ?array
    {
        $rows = [];
        foreach ($entries as $entry) {
            $entry = array_filter($entry, fn (?string $value): bool => $value !== null && $value !== '');
            if ($entry !== []) {
                $rows[] = array_map(fn (string $label, string $value): array => ['label' => $label, 'value' => $value], array_keys($entry), array_values($entry));
            }
        }

        return $rows === [] ? null : ['key' => $key, 'title' => $title, 'purpose' => $purpose[0], 'legal_basis' => $purpose[1], 'retention' => $purpose[2], 'entries' => $rows];
    }

    public static function date(mixed $at): ?string
    {
        return $at === null ? null : self::parse($at)->format('d.m.Y');
    }

    public static function time(mixed $at): ?string
    {
        return $at === null ? null : self::parse($at)->format('d.m.Y, H:i');
    }

    private static function parse(mixed $at): Carbon
    {
        return ($at instanceof DateTimeInterface ? Carbon::instance($at) : Carbon::parse((string) $at))->timezone((string) config('app.timezone'));
    }
}
