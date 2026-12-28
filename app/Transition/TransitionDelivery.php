<?php

namespace App\Transition;

use App\Models\TransitionRound;
use App\Models\TransitionScope;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Versand der Meldung zum Übertritt an EduKSX-Ident (#510 Paket 4, KONZEPT-IDENT UT3, UT8, UT10): jede Minute, was aussteht; Wiederholung mit
 * wachsendem Abstand ohne Ende; täglicher Abgleich mit dem Stand in Ident. Der Abschluss in der Registry wartet nie darauf. Sicherheitsprotokoll
 * nur mit IDs und Nummern.
 */
final class TransitionDelivery
{
    /** Grösster Abstand zwischen zwei Versuchen in Minuten. */
    private const MAX_BACKOFF = 360;

    /** Ab so vielen Monaten ohne Bestätigung darf der Betrieb einen Abschluss von Hand erledigen (Dauer ZU PRÜFEN). */
    public const SETTLE_MONTHS = 12;

    /** @return array{confirmed: int, failed: int} */
    public static function send(): array
    {
        $result = ['confirmed' => 0, 'failed' => 0];
        if (! TransitionReporting::allowed()) {
            return $result;
        }
        $due = TransitionReporting::pending()
            // Unbestätigter Stand nach dem Zurückspielen einer Sicherung: nur Abschlüsse gehen hinaus (Auflage 1516)
            ->where(fn (Builder $q) => $q->where('state', TransitionScope::CLOSED)->orWhereDoesntHave('round', self::held(...)))
            ->where(fn (Builder $q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            // Abschlüsse zuerst: Sie beenden Zugänge
            ->orderBy('state')->orderBy('next_attempt_at')->orderBy('id')->limit(50)->get();
        foreach ($due as $scope) {
            if (self::deliver($scope)) {
                $result['confirmed']++;

                continue;
            }
            $result['failed']++;
            if ($scope->refresh()->last_error === 'unreachable') {
                break;   // die übrigen kommen mit dem nächsten Lauf, statt je 20 Sekunden zu warten
            }
        }

        return $result;
    }

    /** @param  Builder<TransitionRound>  $rounds */
    private static function held(Builder $rounds): void
    {
        $rounds->where('status', RoundStatus::Open->value)->whereNotNull('restored_at');
    }

    private static function deliver(TransitionScope $scope): bool
    {
        if (! IdentTransitionClient::configured()) {
            // ohne Einrichtung geht nichts hinaus: Ident kennt den Übertritt dadurch nicht
            return self::failed($scope, $scope->sequence, 'not_configured');
        }
        $report = TransitionReporting::prepare($scope);
        if ($report === null) {
            return false;
        }
        $answer = IdentTransitionClient::put($report);
        if (is_string($answer)) {
            return self::failed($scope, $report['sequence'], $answer);
        }
        if (! $answer['conflict'] && $answer['sequence'] === $report['sequence'] && $answer['state'] === $report['state']) {
            TransitionReporting::confirm($scope, $report['sequence']);

            return true;
        }
        self::catchUp($scope, $answer);

        return $scope->isConfirmed() || self::failed($scope, $scope->sequence, 'outdated');
    }

    /**
     * Täglicher Abgleich (UT8): bestätigte Stände mit Ident vergleichen, z. B. nach dem Zurückspielen einer Sicherung auf einer der beiden
     * Seiten. Weicht Ident ab, geht der Stand mit dem nächsten Lauf neu hinaus; was noch aussteht, ebenfalls, ohne den Abstand abzuwarten.
     * Lässt sich ein Stand nicht prüfen, steht die Ursache unter Administration › System.
     *
     * @return array{differences: int, failed: int}
     */
    public static function reconcile(): array
    {
        $result = ['differences' => 0, 'failed' => 0];
        if (! TransitionReporting::allowed() || ! IdentTransitionClient::configured()) {
            return $result;
        }
        TransitionReporting::pending()->whereNotNull('next_attempt_at')->toBase()->update(['next_attempt_at' => null, 'updated_at' => now()]);
        $scopes = TransitionScope::query()->with('round')->whereNotNull('reported_at')
            ->where(fn (Builder $q) => $q->whereColumn('confirmed_sequence', 'sequence')
                ->orWhere(fn (Builder $q) => $q->where('state', TransitionScope::OPEN)->whereHas('round', self::held(...))))
            ->where(fn (Builder $q) => $q->where('state', TransitionScope::OPEN)->orWhereNotNull('final_report'))->orderBy('id')->get();
        foreach ($scopes as $scope) {
            $answer = IdentTransitionClient::get($scope->reference, $scope->organization_id);
            $error = null;
            if ($scope->state === TransitionScope::OPEN && $scope->round?->isHeld() === true && ! is_string($answer)) {
                // Gesperrt: nur einen Abschluss aus Ident übernehmen, nichts neu nummerieren; gemeldet wird erst der bestätigte Stand
                $result['differences'] += $answer['state'] === TransitionScope::CLOSED && self::catchUp($scope, $answer) ? 1 : 0;
            } elseif ($answer === 'unknown') {
                // Einen abgeschlossenen Übertritt darf Ident schon gelöscht haben (UT11)
                $result['differences'] += $scope->state === TransitionScope::OPEN && $scope->round?->isHeld() !== true ? self::resend($scope) : 0;
            } elseif (is_string($answer)) {
                $error = $answer;
                $result['failed']++;
            } elseif ($answer['state'] !== $scope->state || ($scope->state === TransitionScope::OPEN && $answer['sequence'] !== $scope->sequence)) {
                $result['differences'] += self::catchUp($scope, $answer, $scope->sequence) ? 1 : 0;
            }
            if ($scope->last_error !== $error) {
                TransitionScope::query()->whereKey($scope->id)->whereColumn('confirmed_sequence', 'sequence')->toBase()
                    ->update(['last_error' => $error, 'updated_at' => now()]);
            }
            if ($error === 'unreachable') {
                break;
            }
        }

        return $result;
    }

    /**
     * Ident hat einen anderen Stand. Ein Abschluss in Ident gilt und wird übernommen; sonst wird der Stand hier mit einer höheren Nummer
     * neu gemeldet. Die Einschulung selbst bleibt unverändert: Für Rollen aus Ident zählt allein der Übertritt (UT8). Mit $compared gilt die
     * Antwort nur, solange hier noch diese Nummer bestätigt ist; der nächste Lauf vergleicht sonst neu.
     *
     * @param  array{state: string, sequence: int, conflict: bool}  $ident
     */
    private static function catchUp(TransitionScope $scope, array $ident, ?int $compared = null): bool
    {
        $changed = DB::transaction(function () use ($scope, $ident, $compared): bool {
            $locked = TransitionScope::query()->whereKey($scope->id)->lockForUpdate()->first();
            if ($locked === null || ($compared !== null && ($locked->sequence !== $compared || ! $locked->isConfirmed()))) {
                return false;
            }
            if ($ident['state'] === TransitionScope::CLOSED) {
                // Die Frist für den letzten Stand läuft ab dem bestätigten Abschluss, nie ab der Bestätigung eines offenen Standes (Auflage 1526)
                $since = $locked->state === TransitionScope::CLOSED && $locked->isConfirmed() ? $locked->confirmed_at : now();
                if ($locked->state === TransitionScope::OPEN) {
                    TransitionScopes::closeScope($locked);
                    $locked->refresh();
                }
                $sequence = max($locked->sequence, $ident['sequence']);
                $locked->forceFill(['sequence' => $sequence, 'confirmed_sequence' => $sequence, 'confirmed_at' => $since,
                    'attempts' => 0, 'next_attempt_at' => null, 'last_error' => null])->save();
                TransitionReporting::forgetClaims($locked);
            } else {
                $locked->forceFill(['sequence' => max($locked->sequence, $ident['sequence'] + 1), 'confirmed_sequence' => null, 'confirmed_at' => null])->save();
            }
            SecurityLog::record('transition.ident_differs', $locked->organization_id, ['transition_scope_id' => $locked->id, 'round_id' => $locked->transition_round_id,
                'ident_state' => $ident['state'], 'ident_sequence' => $ident['sequence'], 'sequence' => $locked->sequence], actor: Actor::system());

            return true;
        });
        $scope->refresh();

        return $changed;
    }

    /** Ident kennt den bestätigten offenen Stand nicht mehr. Gibt die Anzahl der neu zu meldenden Stände zurück (0 oder 1). */
    private static function resend(TransitionScope $scope): int
    {
        return TransitionScope::query()->whereKey($scope->id)->where('state', TransitionScope::OPEN)->where('sequence', $scope->sequence)->toBase()
            ->update(['confirmed_sequence' => null, 'confirmed_at' => null, 'next_attempt_at' => null, 'updated_at' => now()]);
    }

    /** Nur für die versuchte Nummer: Was inzwischen neu dazukam, z. B. der Abschluss, wartet nicht wegen eines früheren Fehlers. */
    private static function failed(TransitionScope $scope, int $sequence, string $error): bool
    {
        $attempts = $scope->attempts + 1;
        TransitionReporting::pending()->whereKey($scope->id)->where('sequence', $sequence)->toBase()->update([
            'attempts' => $attempts, 'last_error' => $error, 'updated_at' => now(),
            'next_attempt_at' => now()->addMinutes(min(self::MAX_BACKOFF, 2 ** min($attempts - 1, 9))),
        ]);

        return false;
    }

    /** Beim Einschalten: offene Einschulungen ohne Übertritt aufnehmen, nie wiedergeöffnete (UT8) und nie mit einem Schuljahr ausserhalb der Grenzen, das Ident abweist (UT15). */
    public static function adopt(): int
    {
        $adopted = 0;
        foreach (TransitionRound::query()->accessible()->whereNull('reopened_at')->pluck('id') as $id) {
            $adopted += DB::transaction(function () use ($id): int {
                $round = TransitionRound::query()->whereKey($id)->lockForUpdate()->first();
                if ($round === null || ! $round->isAccessible() || $round->isReopened() || ! $round->schoolYearOpenable() || TransitionScope::query()->where('transition_round_id', $id)->exists()) {
                    return 0;
                }
                TransitionScopes::open($round);

                return 1;
            });
        }

        return $adopted;
    }

    /**
     * Einen Abschluss, den Ident nach 12 Monaten nicht bestätigt hat, von Hand erledigen, nachdem das Ende in Ident geprüft ist (Auflage
     * 1512). Ist die Einschulung schon gelöscht, gilt die ID des Übertritts aus dem Sicherheitsprotokoll. Gibt false zurück, wenn er nicht
     * dafür in Frage kommt.
     */
    public static function settle(string $id): bool
    {
        if (! Str::isUuid($id)) {
            return false;
        }

        return DB::transaction(function () use ($id): bool {
            $scope = TransitionReporting::pending()->where(fn (Builder $q) => $q->where('transition_round_id', $id)->orWhere('id', $id))
                ->where('state', TransitionScope::CLOSED)
                ->where('closed_at', '<=', now()->subMonthsNoOverflow(self::SETTLE_MONTHS))->lockForUpdate()->first();
            if ($scope === null) {
                return false;
            }
            $scope->forceFill(['confirmed_sequence' => $scope->sequence, 'confirmed_at' => now(), 'attempts' => 0, 'next_attempt_at' => null, 'last_error' => null])->save();
            TransitionReporting::forgetClaims($scope);
            SecurityLog::record('transition.settled_by_hand', $scope->organization_id, ['transition_scope_id' => $scope->id, 'round_id' => $scope->transition_round_id], actor: Actor::system());

            return true;
        });
    }
}
