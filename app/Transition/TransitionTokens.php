<?php

namespace App\Transition;

use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\TransitionScope;
use App\Models\TransitionScopeMunicipality;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Str;

/**
 * Bindung einer Zuweisung aus EduKSX-Ident an den Übertritt, den sie nennt (#510 Paket 5, KONZEPT-IDENT UT2, UT8): Sie gilt nur, solange
 * genau dieser Übertritt offen ist, nur für die eigene Gemeinde und höchstens bis zu dessen Ende. Nach dem Wiederöffnen gilt sie nicht mehr;
 * die Kennung der Gemeinde auf der Plattform genügt nie.
 */
final class TransitionTokens
{
    private const TRANSITION = 'transition';

    private const MUNICIPALITY = 'sending_organization';

    /**
     * Einschulung, für die diese Geltungsbereiche gelten; sonst null.
     *
     * @param  array<string, string>  $scopes
     */
    public static function round(array $scopes, SendingMunicipality $municipality, ?DateTimeInterface $until): ?TransitionRound
    {
        $transition = $scopes[self::TRANSITION] ?? '';
        $reference = $scopes[self::MUNICIPALITY] ?? '';
        // ein engerer oder unbekannter Geltungsbereich ist nie stillschweigend die ganze Gemeinde
        if (array_diff(array_keys($scopes), ['organization', self::TRANSITION, self::MUNICIPALITY]) !== []
            || ! Str::isUuid($transition) || ! Str::isUuid($reference) || $until === null) {
            return null;
        }
        $scope = TransitionScope::query()->where('reference', $transition)->where('state', TransitionScope::OPEN)->with('round')->first();
        $round = $scope?->round;
        if ($scope === null || $round === null || ! $round->isAccessible() || $round->isReopened()
            || CarbonImmutable::instance($until)->greaterThan(self::endsAt($round))) {
            return null;
        }

        return TransitionScopeMunicipality::query()->where('transition_scope_id', $scope->id)->where('reference', $reference)
            ->where('sending_municipality_id', $municipality->id)->exists() ? $round : null;
    }

    /** Zuweisungen enden spätestens am 31. Juli (UT8), auch wenn die Registry einen späteren Stichtag führt (Auflage 1532). */
    private static function endsAt(TransitionRound $round): CarbonImmutable
    {
        $latest = CarbonImmutable::create($round->school_year_start, 8, 1, 0, 0, 0, RetentionDates::TIMEZONE);
        $ends = $round->accessEndsAt();

        return $latest !== null && $latest->lessThan($ends) ? $latest : $ends;
    }
}
