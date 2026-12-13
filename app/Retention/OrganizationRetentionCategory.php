<?php

namespace App\Retention;

use Carbon\CarbonImmutable;

/**
 * Kategorie des Lösch-Jobs ohne Bezug zu einer Einschulung (#257): Konten der Primar-Verwaltung, Warteschlange. Gleiche
 * Regeln wie RetentionCategory: $apply=false zählt nur, derselbe Code für Vorschau und Lauf, wiederholbar, nur die
 * eigene Organisation.
 */
interface OrganizationRetentionCategory
{
    public function key(): string;

    public function process(CarbonImmutable $asOf, bool $apply): RetentionCount;
}
