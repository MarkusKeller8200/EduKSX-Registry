<?php

namespace App\Career;

/** Stufe der Volksschule Kanton Zürich mit zulässigen Jahrgängen (Kindergarten 1–2, Primar 1–6, Sek 1–3). */
enum SchoolLevel: string
{
    case Kindergarten = 'kindergarten';
    case Primary = 'primary';
    case Secondary = 'secondary';

    public function label(): string
    {
        return match ($this) {
            self::Kindergarten => 'Kindergarten',
            self::Primary => 'Primarstufe',
            self::Secondary => 'Sekundarstufe',
        };
    }

    public function maxGrade(): int
    {
        return match ($this) {
            self::Kindergarten => 2,
            self::Primary => 6,
            self::Secondary => 3,
        };
    }

    /** Kurzform für Tabellen, z. B. «Sek 2», «Primar 6», «KG 1». */
    public function short(int $grade): string
    {
        return match ($this) {
            self::Kindergarten => "KG\u{00A0}{$grade}",
            self::Primary => "Primar\u{00A0}{$grade}",
            self::Secondary => "Sek\u{00A0}{$grade}",
        };
    }

    /** @return list<array{value: string, label: string, max_grade: int}> */
    public static function options(): array
    {
        return array_map(fn (self $level): array => ['value' => $level->value, 'label' => $level->label(), 'max_grade' => $level->maxGrade()], self::cases());
    }
}
