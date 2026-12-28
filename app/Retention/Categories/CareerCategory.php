<?php

namespace App\Retention\Categories;

use App\Career\LearnerDeletion;
use App\Retention\OrganizationRetentionCategory;
use App\Retention\RetentionCount;
use Carbon\CarbonImmutable;

/**
 * Schullaufbahn ausgetretener Personen (#256, Story 22-8, R9): nur zählen. Gelöscht wird auf Knopfdruck
 * (Verwaltung › Schullaufbahn › Löschvorschlag, Recht learners.delete), nie durch den Lösch-Job – auch nicht mit
 * active=true. Gezählt: Personen mit geltendem Löschvorschlag (fällig) bzw. mit Rekurs-Sperre (zurückgestellt).
 */
final class CareerCategory implements OrganizationRetentionCategory
{
    public function key(): string
    {
        return 'career';
    }

    public function process(CarbonImmutable $asOf, bool $apply): RetentionCount
    {
        $count = new RetentionCount;
        $proposals = LearnerDeletion::proposals($asOf);
        $count->deleted = count($proposals['items']);
        $count->deferredAppeal = $proposals['held'];
        $count->deferredRestricted = $proposals['restricted'];

        return $count;
    }
}
