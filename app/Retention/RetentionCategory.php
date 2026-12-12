<?php

namespace App\Retention;

use App\Models\TransitionRound;
use Carbon\CarbonImmutable;

/**
 * Eine Kategorie des Lösch-Jobs (#22). process() zählt mit $apply=false nur (Vorschau, Kategorie inaktiv) und löscht mit
 * $apply=true; derselbe Code für beides, damit Vorschau und Lauf übereinstimmen. Wiederholbar: ein zweiter Lauf
 * findet nichts mehr.
 */
interface RetentionCategory
{
    /** Schlüssel wie in RetentionCatalog und config registry.retention.categories */
    public function key(): string;

    public function process(TransitionRound $round, CarbonImmutable $asOf, bool $apply): RetentionCount;
}
