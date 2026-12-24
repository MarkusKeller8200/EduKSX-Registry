<?php

namespace App\Transition;

use App\Access\RoleModel;
use App\Models\TransitionRound;
use App\Models\TransitionScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Schalter für die Meldung des Übertritts an EduKSX-Ident und Übersicht, was dort noch aussteht (#510 Paket 3, KONZEPT-IDENT UT3, UT8, UT13).
 * Ab Werk aus. Die Meldung selbst folgt mit Paket 4; einschalten lässt sie sich erst, wenn Tokens den Übertritt nennen (Paket 5).
 *
 * Ausschalten betrifft nur neue Übertritte: Einmal gemeldete behalten `reporting_since`, damit ihr Abschluss Ident noch erreicht (1511).
 */
final class TransitionReporting
{
    public const SWITCH = 'registry.ident_transitions';

    /** Ab so vielen Tagen ohne Bestätigung ist ein ausstehender Abschluss ein Fehler (Plan 510, Abschnitt 4). */
    public const OVERDUE_DAYS = 30;

    public static function wanted(): bool
    {
        return config(self::SWITCH.'.enabled') === true;
    }

    public static function enabled(): bool
    {
        return self::wanted() && self::problems() === [];
    }

    /**
     * Darf ein Stand die Registry überhaupt verlassen? Gilt unabhängig vom Schalter bei jedem Versand, auch für ausstehende Abschlüsse, im
     * Abgleich und in Befehlen (1510, 1524).
     */
    public static function mayLeave(): bool
    {
        return RoleModel::withoutRealData();
    }

    /** @return list<string> was zum Einschalten fehlt */
    public static function problems(): array
    {
        return array_values(array_filter([
            self::mayLeave() ? null : 'Mit echten Daten gesperrt, bis die rechtliche Prüfung vorliegt (docs/DATENSCHUTZ.md, Auflage 1510).',
            // entfällt mit Paket 5: vorher prüft die Registry den Übertritt im Token nicht (Auflage 1511)
            app()->runningUnitTests() ? null : 'Die Meldung ist noch nicht fertig gebaut (Issue #510).',
        ]));
    }

    /** Steht der Abschluss dieser Einschulung in Ident noch aus? Gilt auch nach dem Wiederöffnen und bei ausgeschaltetem Schalter. */
    public static function closingPending(TransitionRound $round): bool
    {
        return self::pendingClosings()->where('transition_round_id', $round->id)->exists();
    }

    /** @return array{pending: int, overdue: int} ausstehende Abschlüsse der Schule, auch von gelöschten Einschulungen */
    public static function counts(): array
    {
        return [
            'pending' => self::pendingClosings()->count(),
            'overdue' => self::pendingClosings()->where('closed_at', '<=', Carbon::now()->subDays(self::OVERDUE_DAYS))->count(),
        ];
    }

    /** @return Builder<TransitionScope> */
    private static function pendingClosings(): Builder
    {
        return TransitionScope::query()->where('state', TransitionScope::CLOSED)->whereNotNull('reporting_since')
            ->where(fn (Builder $query) => $query->whereNull('confirmed_sequence')->orWhereColumn('confirmed_sequence', '<', 'sequence'));
    }
}
