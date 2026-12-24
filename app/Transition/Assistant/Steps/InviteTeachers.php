<?php

namespace App\Transition\Assistant\Steps;

use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;

/** Schritt 5: Einladung an die Klassenlehrpersonen der 6. Klassen (#112 Sammelversand). */
final class InviteTeachers extends BaseStep
{
    public function key(): string
    {
        return 'invite_teachers';
    }

    public function order(): int
    {
        return 50;
    }

    public function label(): string
    {
        return 'Einladung an die Klassenlehrpersonen der 6. Klassen';
    }

    public function office(): string
    {
        return 'Verwaltung Sek';
    }

    public function state(RoundSnapshot $snapshot): StepState
    {
        $classes = $snapshot->classes();

        return self::fromCounts($classes['invited'], $classes['total']);
    }

    public function progress(RoundSnapshot $snapshot): string
    {
        $classes = $snapshot->classes();

        return $classes['invited'].' von '.$classes['total'].' Klassen mit gültigem Link';
    }

    public function link(RoundSnapshot $snapshot): ?array
    {
        if ($snapshot->can('invitations.write') && ! $snapshot->closed() && ! $snapshot->round->isHeld()) {
            return ['href' => '/verwaltung/einschulungen/'.$snapshot->round->id.'/pruefliste#sammelversand', 'label' => 'Einladungen gesammelt versenden'];
        }

        return $snapshot->can('placement_decisions.read')
            ? ['href' => '/verwaltung/einschulungen/'.$snapshot->round->id.'/klassen', 'label' => 'Klassen und Zugänge']
            : null;
    }
}
