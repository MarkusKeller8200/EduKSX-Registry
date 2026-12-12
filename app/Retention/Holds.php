<?php

namespace App\Retention;

use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Löschsperren des Lösch-Jobs (#22):
 *
 * - Rekurs (Auflagen 91, 915): Stufe 3 hängig (an die Schulpflege überwiesen, noch kein Entscheid), Rekurs eingereicht
 *   und nicht entschieden, oder Rekursfrist läuft noch (Eröffnung bzw. Entscheid der Stufe 3 + Frist; Rekursentscheid
 *   + Frist für den Weiterzug). Frist registry.retention.appeal_period_days (Vorschlag 30 Tage). Gilt nicht für K4 (U14).
 *   Stufe 3 entschieden, aber noch nicht eröffnet (`notified_on` leer): gesperrt, weil die Rekursfrist erst mit der
 *   Eröffnung läuft (Auflage 957).
 * - Signaturdienst (wie Auflage 222): Dokument beim Dienst noch nicht gelöscht.
 */
final class Holds
{
    /**
     * IDs der Kinder der Einschulung mit Rekurs-Sperre.
     *
     * @return array<string, true>
     */
    public static function appealHeld(TransitionRound $round, CarbonImmutable $asOf): array
    {
        $ids = self::appealQuery($asOf)
            ->whereIn('transition_student_id', TransitionStudent::query()->where('transition_round_id', $round->id)->select('id'))
            ->distinct()->pluck('transition_student_id')->all();

        return array_fill_keys(array_map('strval', $ids), true);
    }

    /** Rekurs-Sperre für ein Kind (in der Transaktion erneut geprüft). */
    public static function appealPending(string $studentId, CarbonImmutable $asOf): bool
    {
        return self::appealQuery($asOf)->where('transition_student_id', $studentId)->exists();
    }

    /**
     * IDs der Kinder der Einschulung mit Dokument beim Signaturdienst, das dort noch nicht gelöscht ist; optional nur
     * Aufträge einer Art bzw. ohne eine Art.
     *
     * @return array<string, true>
     */
    public static function remoteHeld(TransitionRound $round, ?string $kind = null, ?string $exceptKind = null): array
    {
        $ids = self::remoteQuery($kind, $exceptKind)
            ->whereIn('transition_student_id', TransitionStudent::query()->where('transition_round_id', $round->id)->select('id'))
            ->distinct()->pluck('transition_student_id')->all();

        return array_fill_keys(array_map('strval', $ids), true);
    }

    public static function remotePending(string $studentId, ?string $kind = null, ?string $exceptKind = null): bool
    {
        return self::remoteQuery($kind, $exceptKind)->where('transition_student_id', $studentId)->exists();
    }

    /** @return Builder<SignatureRequest> */
    private static function remoteQuery(?string $kind, ?string $exceptKind): Builder
    {
        return SignatureRequest::query()->whereNotNull('provider_document_id')->whereNull('remote_deleted_at')
            ->when($kind !== null, fn (Builder $q) => $q->where('document_kind', $kind))
            ->when($exceptKind !== null, fn (Builder $q) => $q->where('document_kind', '!=', $exceptKind));
    }

    /** @return Builder<PlacementDecision> */
    private static function appealQuery(CarbonImmutable $asOf): Builder
    {
        $days = RetentionDates::int('appeal_period_days', 30);
        // Datumsspalten (Kalendertag): Frist läuft, solange Datum + Frist nach dem Stichtag liegt
        $since = $asOf->setTimezone(RetentionDates::TIMEZONE)->subDays($days)->toDateString();

        return PlacementDecision::query()->where(function (Builder $q) use ($since): void {
            $q->where(fn (Builder $w) => $w->whereNotNull('appeal_filed_on')->whereNull('appeal_decided_on'))
                ->orWhere(fn (Builder $w) => $w->whereNotNull('referred_on')->whereNull('decided_on'))
                ->orWhere(fn (Builder $w) => $w->whereNotNull('appeal_decided_on')->whereDate('appeal_decided_on', '>=', $since))
                ->orWhere(fn (Builder $w) => $w->where('stage', 3)->whereNull('appeal_filed_on')->whereNotNull('decided_on')
                    ->where(fn (Builder $d) => $d->whereNull('notified_on')->orWhereDate('decided_on', '>=', $since)->orWhereDate('notified_on', '>=', $since)));
        });
    }
}
