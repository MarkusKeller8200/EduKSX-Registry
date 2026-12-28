<?php

namespace App\Transition\Assistant\Steps;

use App\Models\TransitionClass;
use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;
use App\Transition\ClassStatus;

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
        return 'Klassenlehrpersonen einladen';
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

        return $classes['invited'].' von '.$classes['total'].' Klassen eingeladen';
    }

    public function measure(RoundSnapshot $snapshot): array
    {
        $classes = $snapshot->classes();

        return ['done' => $classes['invited'], 'total' => $classes['total'], 'text' => $this->progress($snapshot)];
    }

    /** Ohne Klassenlehrperson geht für die Klasse keine Einladung. */
    public function attention(RoundSnapshot $snapshot): ?string
    {
        $missing = $snapshot->remember('classes_without_teacher', fn (): int => $snapshot->sight()->classes(TransitionClass::query())
            ->where('transition_round_id', $snapshot->round->id)->where('status', '!=', ClassStatus::Submitted->value)->whereDoesntHave('teachers')->count());

        return match ($missing) {
            0 => null,
            1 => '1 Klasse ohne Klassenlehrperson',
            default => $missing.' Klassen ohne Klassenlehrperson',
        };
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
