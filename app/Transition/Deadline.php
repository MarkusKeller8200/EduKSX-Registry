<?php

namespace App\Transition;

use App\Models\PlacementDecision;
use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use App\Support\RegistrySettings;
use Illuminate\Support\Carbon;

/**
 * Fristen der Klassenlehrperson (Story H1, #21). Massgebend ist der letzte Tag, an dem sie noch ändern kann:
 *
 * - Frist ZE1 der Einschulung (`submission_due_on`);
 * - für ein Kind, dessen Eltern dem ZE1 nicht zugestimmt haben, die Frist ZE2 (`second_submission_due_on`), falls gesetzt;
 * - eine verlängerte Frist der Klasse (`deadline_extended_until`) gilt, wenn sie später liegt.
 *
 * Nach dem Ende dieses Tages (Zeitzone der App) ist nur noch Lesen und PDF möglich.
 */
final class Deadline
{
    /** So viele Tage vorher gilt eine Frist als nah (Dashboard, Ablauf; #662, #664). */
    public const SOON_DAYS = 14;

    /** Frist der Klasse (ZE1 oder Verlängerung), z. B. für die Klassenliste. */
    public static function forClass(TransitionClass $class): Carbon
    {
        return self::later($class->round->submission_due_on, $class->deadline_extended_until);
    }

    /** Frist für ein Kind: ZE2, wenn die Eltern dem ZE1 nicht zugestimmt haben, sonst ZE1; Verlängerung der Klasse zählt. */
    public static function forStudent(TransitionStudent $student): Carbon
    {
        // Einschulung direkt am Kind: auch ohne Klasse (#159 Teil B)
        $round = $student->round;
        $base = $round->submission_due_on;
        /** @var PlacementDecision|null $first */
        $first = $student->placementDecisions->firstWhere('stage', 1);
        if ($first?->parent_consent === ParentConsent::Disagreed->value && $round->second_submission_due_on !== null) {
            $base = self::later($base, $round->second_submission_due_on);
        }

        return self::later($base, $student->transitionClass?->deadline_extended_until);
    }

    public static function passed(Carbon $deadline, ?Carbon $now = null): bool
    {
        return ($now ?? now())->greaterThan($deadline->copy()->endOfDay());
    }

    /** Frist noch nicht vorbei, aber höchstens {@see SOON_DAYS} Tage entfernt. */
    public static function soon(Carbon $deadline, ?Carbon $now = null): bool
    {
        $now ??= now();

        return ! self::passed($deadline, $now) && $deadline->copy()->startOfDay()->lessThanOrEqualTo($now->copy()->addDays(self::SOON_DAYS));
    }

    public static function studentLocked(TransitionStudent $student): bool
    {
        return self::passed(self::forStudent($student));
    }

    /** Meldung im Zugang der Klassenlehrperson: Sperre erklären und Kontakt der Verwaltung nennen. */
    public static function lockedMessage(Carbon $deadline): string
    {
        return 'Die Frist ist am '.$deadline->format('d.m.Y').' abgelaufen. Die Angaben sind nur noch lesbar. '
            .'Für Änderungen oder eine Fristverlängerung wenden Sie sich bitte an: '.RegistrySettings::contact().'.';
    }

    private static function later(Carbon $date, ?Carbon $other): Carbon
    {
        return $other !== null && $other->greaterThan($date) ? $other->copy() : $date->copy();
    }
}
