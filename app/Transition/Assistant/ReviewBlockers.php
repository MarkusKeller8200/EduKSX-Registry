<?php

namespace App\Transition\Assistant;

use App\Models\TransitionClass;
use App\Models\TransitionTeacher;
use App\Transition\Access\InvitationService;
use Illuminate\Support\Collection;

/**
 * Fehler, die eine Bestätigung «geprüft» sperren (#690): Klasse ohne Lehrperson, fehlende oder ungültige Adresse (nur lokal
 * geprüft, Auflage 245). Kinder ohne Klasse prüft {@see MunicipalityReviewService}. Eine nicht freigegebene Domain, mögliche
 * Doppelte und Elternadressen sind nur Hinweise.
 */
final class ReviewBlockers
{
    public const MISSING = 'Adresse fehlt';

    public const INVALID = 'Adresse ungültig';

    public static function address(TransitionTeacher $teacher): ?string
    {
        return match (true) {
            trim($teacher->email) === '' => self::MISSING,
            ! InvitationService::syntacticallyValid($teacher->email) => self::INVALID,
            default => null,
        };
    }

    /**
     * Meldung für die Person, die bestätigen will, nur mit Klassen; null = nichts sperrt.
     *
     * @param  Collection<int, TransitionClass>  $classes  mit geladenen `teachers`
     */
    public static function message(Collection $classes): ?string
    {
        $names = fn (Collection $list): string => $list->pluck('name')->unique()->implode(', ');
        $empty = $classes->filter(fn (TransitionClass $c): bool => $c->teachers->isEmpty());
        $invalid = $classes->filter(fn (TransitionClass $c): bool => $c->teachers->contains(fn (TransitionTeacher $t): bool => self::address($t) !== null));
        $parts = array_filter([
            $empty->isEmpty() ? null : 'Ohne Lehrperson: '.$names($empty).'.',
            $invalid->isEmpty() ? null : 'Adresse der Lehrperson fehlt oder ist ungültig: '.$names($invalid).'.',
        ]);

        return $parts === [] ? null : 'Bitte zuerst korrigieren. '.implode(' ', $parts);
    }
}
