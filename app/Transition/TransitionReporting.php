<?php

namespace App\Transition;

use App\Access\RoleModel;
use App\Models\TransitionClaim;
use App\Models\TransitionRound;
use App\Models\TransitionScope;
use App\Models\TransitionScopeClass;
use App\Models\TransitionScopeMunicipality;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Meldung zum Übertritt an EduKSX-Ident (#510 Paket 3, KONZEPT-IDENT UT2, UT3, UT8): was gemeldet würde, was Ident bestätigt hat und was
 * noch aussteht. Versand: TransitionDelivery. Mit echten Daten gesperrt (UT13, Auflage 1510); Tokens aus Ident gelten nur für den offenen
 * Übertritt, den sie nennen (TransitionTokens, Auflage 1511).
 */
final class TransitionReporting
{
    /** Tage nach der Bestätigung, bis der letzte Stand gelöscht wird (Dauer ZU PRÜFEN, EduKSX-Architektur #22). */
    public const KEEP_DAYS = 30;

    /** Ab so vielen Tagen ohne Bestätigung ist ein ausstehender Abschluss ein Fehler. */
    public const OVERDUE_DAYS = 30;

    public static function wanted(): bool
    {
        return config('registry.ident_transitions.enabled') === true;
    }

    /** Dürfen in dieser Umgebung überhaupt Meldungen hinausgehen? Auch für ausstehende Abschlüsse nach dem Ausschalten. */
    public static function allowed(): bool
    {
        return RoleModel::withoutRealData();
    }

    /** Werden neue Übertritte gemeldet? */
    public static function active(): bool
    {
        return self::wanted() && self::allowed();
    }

    /**
     * Inhalt der Meldung nach `spec/v2/transition-report`: feste Positivliste (Auflage 1509), nur zufällige Kennungen. Einzelne Kinder
     * (Fall C) gibt es noch nicht (Paket 8).
     *
     * @return array{transition_id: string, organization_id: string, school_year: int, state: string, sequence: int, sending_organizations: list<string>, classes: list<string>, single_cases: list<string>}
     */
    public static function report(TransitionScope $scope): array
    {
        $references = $scope->final_report ?? self::references($scope);

        return [
            'transition_id' => $scope->reference,
            'organization_id' => $scope->organization_id,
            'school_year' => $scope->school_year_start,
            'state' => $scope->state,
            'sequence' => $scope->sequence,
            'sending_organizations' => $references['sending_organizations'],
            'classes' => $references['classes'],
            'single_cases' => [],
        ];
    }

    /**
     * Kennungen des aktuellen Standes, sortiert: Die Reihenfolge verrät nicht, wann eine dazukam.
     *
     * @return array{sending_organizations: list<string>, classes: list<string>}
     */
    public static function references(TransitionScope $scope): array
    {
        return [
            'sending_organizations' => array_values(TransitionScopeMunicipality::query()->where('transition_scope_id', $scope->id)
                ->orderBy('reference')->pluck('reference')->map(fn ($id): string => (string) $id)->all()),
            'classes' => array_values(TransitionScopeClass::query()->where('transition_scope_id', $scope->id)
                ->orderBy('reference')->pluck('reference')->map(fn ($id): string => (string) $id)->all()),
        ];
    }

    /**
     * Stand, den Ident noch nicht bestätigt hat. Was Ident schon kennen kann, steht auch nach dem Ausschalten aus (Auflage 1511); einen
     * abgeschlossenen Übertritt, der nie gemeldet wurde, kennt Ident nicht.
     *
     * @return Builder<TransitionScope>
     */
    public static function pending(): Builder
    {
        return TransitionScope::query()
            ->where(fn (Builder $q) => $q->whereNull('confirmed_sequence')->orWhereColumn('confirmed_sequence', '!=', 'sequence'))
            ->where(fn (Builder $q) => $q->whereNotNull('reported_at')
                ->when(self::active(), fn (Builder $q) => $q->orWhere('state', TransitionScope::OPEN)));
    }

    /** Tag des Abschlusses, solange ihn Ident nicht bestätigt hat (UT8); sonst null. */
    public static function closingPendingSince(TransitionRound $round): ?string
    {
        return self::pending()->where('transition_round_id', $round->id)->where('state', TransitionScope::CLOSED)->first()?->closed_at?->toDateString();
    }

    /** Hat Ident den Übertritt abgeschlossen, während die Einschulung hier noch offen ist (UT8)? */
    public static function closedInIdentOnly(TransitionRound $round): bool
    {
        // auch während der Sperre nach dem Zurückspielen: Der Hinweis hilft beim Bestätigen des Standes
        return ($round->isAccessible() || $round->isHeld()) && ! $round->isReopened()
            && TransitionScope::query()->where('transition_round_id', $round->id)->where('state', TransitionScope::CLOSED)->exists();
    }

    /**
     * Meldung für einen Versuch: hält unter Sperre zuerst fest, dass Ident den Übertritt ab jetzt kennen kann (auch ohne Antwort), und stellt
     * dann den Stand zusammen. So passen Nummer und Kennungen zusammen, und ein gleichzeitiger Abschluss behält den letzten Stand (Auflage 1524).
     * Null, wenn der Übertritt abgeschlossen und nie gemeldet ist.
     *
     * @return array{transition_id: string, organization_id: string, school_year: int, state: string, sequence: int, sending_organizations: list<string>, classes: list<string>, single_cases: list<string>}|null
     */
    public static function prepare(TransitionScope $scope): ?array
    {
        return DB::transaction(function () use ($scope): ?array {
            $locked = TransitionScope::query()->whereKey($scope->id)->lockForUpdate()->first();
            if ($locked === null || ($locked->reported_at === null && $locked->state === TransitionScope::CLOSED)) {
                return null;
            }
            if ($locked->reported_at === null) {
                $locked->forceFill(['reported_at' => now()])->save();
            }

            return self::report($locked);
        });
    }

    /** Ident hat diese Nummer übernommen. Eine verspätete Bestätigung einer älteren Nummer ändert nichts. */
    public static function confirm(TransitionScope $scope, int $sequence): void
    {
        DB::transaction(function () use ($scope, $sequence): void {
            $locked = TransitionScope::query()->whereKey($scope->id)->lockForUpdate()->first();
            if ($locked === null || $locked->reported_at === null || $sequence > $locked->sequence || $sequence <= (int) $locked->confirmed_sequence) {
                return;
            }
            $locked->forceFill(['confirmed_sequence' => $sequence, 'confirmed_at' => now(), 'attempts' => 0, 'next_attempt_at' => null, 'last_error' => null])->save();
            self::forgetClaims($locked);
        });
        $scope->refresh();
    }

    /** Nach dem bestätigten Abschluss: Ident hat damit alle Codes und Zuweisungen beendet (Auflage 2118). In der Transaktion der Bestätigung. */
    public static function forgetClaims(TransitionScope $scope): void
    {
        if ($scope->state === TransitionScope::CLOSED && $scope->isConfirmed()) {
            TransitionClaim::query()->where('transition_scope_id', $scope->id)->delete();
        }
    }

    /**
     * Täglich (Auflagen 1512, 1524): gemeldete Übertritte, deren Einschulung nicht mehr besteht, abschliessen; letzten Stand 30 Tage nach dem bestätigten Abschluss löschen; Übertritte ohne Einschulung ganz, sobald Ident
     * nichts mehr dazu braucht. Gibt die Anzahl der gelöschten Stände und Übertritte zurück.
     *
     * @return array{reports: int, scopes: int}
     */
    public static function prune(): array
    {
        $done = fn (): Builder => TransitionScope::query()->where('state', TransitionScope::CLOSED)
            ->whereColumn('confirmed_sequence', 'sequence')->where('confirmed_at', '<=', now()->subDays(self::KEEP_DAYS));

        TransitionScope::query()->whereNull('transition_round_id')->where('state', TransitionScope::OPEN)->whereNotNull('reported_at')->get()
            ->each(TransitionScopes::closeScope(...));

        return DB::transaction(fn (): array => [
            'reports' => $done()->whereNotNull('final_report')->toBase()->update(['final_report' => null, 'last_error' => null, 'updated_at' => now()]),
            'scopes' => $done()->whereNull('transition_round_id')->toBase()->delete()
                + TransitionScope::query()->whereNull('transition_round_id')->whereNull('reported_at')->toBase()->delete(),
        ]);
    }

    /**
     * Zeile unter Administration › System: nur Zahlen. Null, solange die Meldung ausgeschaltet ist und nichts aussteht.
     *
     * @return array{status: 'ok'|'warning'|'error', text: string}|null
     */
    public static function check(): ?array
    {
        $closed = fn (): Builder => self::pending()->where('state', TransitionScope::CLOSED);
        $waiting = $closed()->count();
        if ($waiting > 0) {
            $late = $closed()->where('closed_at', '<=', Carbon::now()->subDays(self::OVERDUE_DAYS))->exists();
            $text = "Abschlüsse, die EduKSX-Ident noch nicht bestätigt hat: {$waiting}. Über EduKSX-Ident gibt es in der Registry trotzdem keinen Zugang mehr."
                .($late ? ' Mindestens einer steht seit mehr als '.self::OVERDUE_DAYS.' Tagen aus; bitte dem Betrieb melden.' : '')
                .(self::allowed() ? self::reason() : ' Zurzeit gehen keine Meldungen hinaus.');

            return ['status' => $late || ! self::allowed() ? 'error' : 'warning', 'text' => $text];
        }
        if (! self::wanted()) {
            return null;
        }
        if (! self::allowed()) {
            return ['status' => 'warning', 'text' => 'Eingeschaltet, aber mit echten Daten gesperrt, bis die rechtliche Prüfung vorliegt: Es wird nichts gemeldet (REGISTRY_IDENT_TRANSITIONS).'];
        }
        if (! IdentTransitionClient::configured()) {
            return ['status' => 'error', 'text' => 'Unvollständig eingerichtet: Adresse und eigenes Token prüfen (EDUKSX_IDENT_URL, EDUKSX_IDENT_TRANSITIONS_TOKEN).'];
        }
        $open = self::pending()->count();
        $reason = self::reason();

        return ['status' => $reason === '' ? 'ok' : 'warning', 'text' => 'eingeschaltet'.($open > 0 ? "; noch nicht bestätigte Änderungen: {$open}." : '').$reason];
    }

    /** Häufigste Ursache aus fester Liste, auch aus dem täglichen Abgleich; sonst leer. */
    private static function reason(): string
    {
        $error = TransitionScope::query()->whereNotNull('last_error')->toBase()->selectRaw('last_error, count(*) as n')
            ->groupBy('last_error')->orderByDesc('n')->orderBy('last_error')->value('last_error');

        return isset(IdentTransitionClient::ERRORS[$error]) ? ' Ursache: '.IdentTransitionClient::ERRORS[$error].'.' : '';
    }
}
