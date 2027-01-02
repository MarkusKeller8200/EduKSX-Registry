<?php

namespace App\Transition\Access;

use App\Access\AccessFunctions;
use App\Jobs\SendTransitionCode;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionAssignmentProposal;
use App\Models\TransitionClaim;
use App\Models\TransitionLeadBinding;
use App\Models\TransitionLeadInvitation;
use App\Models\TransitionRound;
use App\Models\TransitionScope;
use App\Transition\TransitionReporting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Codes für Personen abgebender Schulgemeinden bei EduKSX-Ident (#510 Paket 6d, IA13, UT16): hinterlegen, löschen und täglich abgleichen. Jede
 * Kennung steht vor dem Aufruf in `transition_claims`; ein Code ohne Vorschlag und ohne Einladung wird bei Ident gelöscht, bis es gelingt.
 * Kein Aufruf in einer Transaktion. Ab Werk aus, mit echten Daten gesperrt.
 */
final class TransitionCodes
{
    /** So lange gehört eine neue Kennung noch zum laufenden Aufruf, bevor sie als verwaist gilt. */
    private const RESERVED_MINUTES = 5;

    private const MAX_BACKOFF = 360;

    /** Ident nimmt höchstens 14 Tage; abweichende Uhren sollen einen frischen Code nicht abweisen. */
    private const DEPOSIT_DAYS = 14;

    public static function wanted(): bool
    {
        return TransitionReporting::wanted() && config('registry.ident_transitions.access') === true;
    }

    /** Dürfen neue Vorschläge, Einladungen und Codes entstehen? */
    public static function active(): bool
    {
        return self::wanted() && TransitionReporting::allowed() && IdentAccessClient::configured();
    }

    /** Hat Ident den aktuellen Stand bestätigt, und ist der Übertritt offen, nicht wiedergeöffnet und nicht gesperrt? */
    public static function ready(?TransitionScope $scope): bool
    {
        $round = $scope?->round;

        return $scope !== null && $round !== null && $scope->state === TransitionScope::OPEN && $scope->isConfirmed()
            && $round->isAccessible() && ! $round->isReopened() && ! $round->isHeld();
    }

    /**
     * Neuen Code bei Ident hinterlegen. Wer ihn verwendet, trägt danach unter Sperre die Kennung am Vorschlag oder an der Einladung ein;
     * bleibt das aus, löscht {@see cleanUp()} den Code wieder. Der Code steht nur in der Rückgabe.
     *
     * @return array{claim: TransitionClaim, url: string}|string Kennung und Adresse mit Code, sonst Ursache
     */
    public static function deposit(TransitionScope $scope, CarbonInterface $expiresAt): array|string
    {
        if (! self::active() || ! self::ready($scope)) {
            return 'not_configured';
        }
        if (TransitionClaim::query()->where('transition_scope_id', $scope->id)->count() >= IdentAccessClient::MAX) {
            return 'limit';
        }
        $claim = new TransitionClaim;
        $claim->forceFill(['transition_scope_id' => $scope->id, 'claim_id' => (string) Str::uuid(), 'next_attempt_at' => now()->addMinutes(self::RESERVED_MINUTES)])->save();
        $code = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $latest = CarbonImmutable::now()->addDays(self::DEPOSIT_DAYS)->subMinutes(self::RESERVED_MINUTES);
        $answer = IdentAccessClient::deposit($scope, $claim->claim_id, hash('sha256', $code), CarbonImmutable::instance($expiresAt)->min($latest));
        if (is_string($answer)) {
            return $answer;   // auch bei unklarer Antwort nie wiederverwenden: Der Code bleibt vorgemerkt und wird nach der Wartezeit gelöscht
        }

        return ['claim' => $claim, 'url' => $answer['redeem_url'].'#'.$code];
    }

    /** Zuweisung bei Ident beenden: Der Code dazu ist verbraucht, darum eine eigene Kennung; es zählt nur der Auftrag. */
    public static function endAssignment(TransitionScope $scope, string $assignmentId): void
    {
        (new TransitionClaim)->forceFill(['transition_scope_id' => $scope->id, 'claim_id' => (string) Str::uuid(), 'assignment_id' => $assignmentId])->save();
    }

    /** Code nicht oder nicht mehr verwenden: keine Mail damit, und ohne Verweis beim nächsten Lauf löschen, ohne die Wartezeit. */
    public static function release(TransitionClaim $claim): void
    {
        TransitionClaim::query()->whereKey($claim->id)->update(['next_attempt_at' => null]);
    }

    /**
     * Verwaiste Codes bei Ident löschen und vorgemerkte Zuweisungen beenden. Auch nach dem Ausschalten, damit dort nichts bestehen bleibt; in
     * einem abgeschlossenen Übertritt hat Ident alles beendet.
     *
     * @return array{done: int, failed: int}
     */
    public static function cleanUp(): array
    {
        self::dropFailedMails();
        $result = ['done' => 0, 'failed' => 0];
        if (! TransitionReporting::allowed() || ! IdentAccessClient::configured()) {
            return $result;
        }
        $due = self::orphans()->where(fn (Builder $q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->whereIn('transition_scope_id', TransitionScope::query()->where('state', TransitionScope::OPEN)->select('id'))
            ->with('scope')->orderBy('next_attempt_at')->orderBy('id')->limit(50)->get();
        foreach ($due as $claim) {
            $scope = $claim->scope;
            if ($scope === null) {
                continue;
            }
            $error = self::settle($scope, $claim);
            if ($error === null) {
                // inzwischen kann ein Auftrag dazugekommen sein: nur löschen, was erledigt ist
                TransitionClaim::query()->whereKey($claim->id)->where('assignment_id', $claim->assignment_id)->where('end_assignment', $claim->end_assignment)->delete();
                $result['done']++;

                continue;
            }
            $attempts = min($claim->attempts + 1, 1000);
            $claim->forceFill(['attempts' => $attempts, 'next_attempt_at' => now()->addMinutes(min(self::MAX_BACKOFF, 2 ** min($attempts - 1, 9)))])->save();
            $result['failed']++;
            if (in_array($error, ['unreachable', 'unauthorized'], true)) {
                break;   // die übrigen kommen mit dem nächsten Lauf
            }
        }

        return $result;
    }

    /**
     * Code löschen oder Zuweisung beenden. Nach einem Austritt (#1045) auch, was aus dem Code schon entstanden ist: Erledigt ist der Auftrag erst,
     * wenn die Liste von Ident gelesen und dort nichts mehr davon gültig ist.
     */
    private static function settle(TransitionScope $scope, TransitionClaim $claim): ?string
    {
        if ($claim->assignment_id !== null) {
            return IdentAccessClient::endAssignment($scope, $claim->assignment_id);
        }
        $error = IdentAccessClient::deleteClaim($scope, $claim->claim_id);
        if ($error !== null || ! $claim->end_assignment) {
            return $error;
        }
        $assignments = IdentAccessClient::assignments($scope);
        if (is_string($assignments)) {
            return $assignments;
        }
        foreach ($assignments as $id => $assignment) {
            if ($assignment['claim_id'] === $claim->claim_id) {
                $error = IdentAccessClient::endAssignment($scope, $id) ?? $error;
            }
        }

        return $error;
    }

    /** Bricht der Prozess mitten im Versand ab, legt Laravel den Auftrag samt verschlüsseltem Code ab; er wird nie wiederholt (Auflage 2129). */
    private static function dropFailedMails(): void
    {
        $table = config('queue.failed.table');
        if (is_string($table) && config('queue.failed.driver') !== 'null') {
            DB::table($table)->where('payload', 'like', '%'.class_basename(SendTransitionCode::class).'%')->delete();
        }
    }

    /** @return Builder<TransitionClaim> Kennungen ohne Vorschlag und ohne Einladung */
    public static function orphans(): Builder
    {
        return TransitionClaim::query()
            ->whereNotIn('id', TransitionAssignmentProposal::query()->whereNotNull('transition_claim_id')->select('transition_claim_id'))
            ->whereNotIn('id', TransitionLeadInvitation::query()->whereNotNull('transition_claim_id')->select('transition_claim_id'));
    }

    /**
     * Täglich, und bevor die Schule den Stand nach dem Zurückspielen einer Sicherung bestätigt: Zugänge beenden, die Ident nicht mehr führt, und
     * Codes, die nur noch Ident kennt, zum Löschen vormerken. Beendete leben nie auf (Auflage 1539), ein Ausfall oder eine ungültige Antwort
     * beendet nichts. Ergebnis und Ursache stehen am Übertritt und unter Administration › System.
     *
     * @return array{lost: int, ended: int, failed: int}
     */
    public static function reconcile(): array
    {
        $result = ['lost' => 0, 'ended' => 0, 'failed' => 0];
        if (! TransitionReporting::allowed() || ! IdentAccessClient::configured()) {
            return $result;
        }
        foreach (TransitionScope::query()->where('state', TransitionScope::OPEN)->whereNotNull('reported_at')->orderBy('id')->get() as $scope) {
            $compared = self::reconcileScope($scope);
            if (is_string($compared)) {
                $result['failed']++;
                if ($compared === 'unreachable') {
                    break;
                }

                continue;
            }
            $result['lost'] += $compared['lost'];
            $result['ended'] += $compared['ended'];
        }

        return $result;
    }

    /**
     * Einen Übertritt abgleichen; bestätigte Übergaben werden dabei übernommen. `claims` nennt je Kennung, ob der Code eingelöst ist, `assigned`
     * die Kennungen, aus denen bei Ident eine gültige Zuweisung besteht, `origins` je Zuweisung die Kennung ihres Codes.
     *
     * @return array{lost: int, ended: int, claims: array<string, bool>, assigned: list<string>, origins: array<string, string>}|string
     */
    public static function reconcileScope(TransitionScope $scope): array|string
    {
        $asked = CarbonImmutable::now();
        $assignments = IdentAccessClient::assignments($scope);
        if (is_string($assignments)) {
            return self::failed($scope, $assignments);
        }
        $claims = IdentAccessClient::claims($scope);
        if (is_string($claims)) {
            return self::failed($scope, $claims);
        }
        $ended = self::compare($scope, $assignments, $asked);
        TransitionHandovers::adopt($scope, $assignments, $asked);
        $lost = self::keepLost($scope, array_keys($claims));
        self::note($scope, ['access_checked_at' => $asked, 'access_error' => null, 'access_unknown' => self::unknown($assignments)]);

        return ['lost' => $lost, 'ended' => $ended, 'claims' => $claims, 'assigned' => array_values(array_filter(array_column($assignments, 'claim_id'))),
            'origins' => array_filter(array_map(fn (array $a): ?string => $a['claim_id'], $assignments))];
    }

    /**
     * Codes, die nur Ident kennt, zum Löschen vormerken. Unter Sperre: Abgleiche können gleichzeitig laufen, und nach dem Abschluss hat Ident
     * alles beendet.
     *
     * @param  list<string>  $ids
     */
    private static function keepLost(TransitionScope $scope, array $ids): int
    {
        return DB::transaction(function () use ($scope, $ids): int {
            if (TransitionScope::query()->whereKey($scope->id)->lockForUpdate()->first()?->state !== TransitionScope::OPEN) {
                return 0;
            }
            $lost = array_diff($ids, TransitionClaim::query()->where('transition_scope_id', $scope->id)->pluck('claim_id')->all());
            foreach ($lost as $id) {
                (new TransitionClaim)->forceFill(['transition_scope_id' => $scope->id, 'claim_id' => $id])->save();
            }

            return count($lost);
        });
    }

    private static function failed(TransitionScope $scope, string $error): string
    {
        self::note($scope, ['access_error' => $error]);

        return $error;
    }

    /** @param  array<string, mixed>  $values */
    private static function note(TransitionScope $scope, array $values): void
    {
        TransitionScope::query()->whereKey($scope->id)->toBase()->update($values + ['updated_at' => now()]);
    }

    /**
     * Zuweisungen, die nur Ident kennt: Hier geben sie keinen Zugang, dort beendet sie die Rechteverwaltung.
     *
     * @param  array<string, mixed>  $assignments
     */
    private static function unknown(array $assignments): int
    {
        $ids = array_keys($assignments);
        $known = [
            ...TransitionLeadBinding::query()->whereIn('assignment_id', $ids)->pluck('assignment_id')->all(),
            ...TransitionAssignmentBinding::query()->whereIn('assignment_id', $ids)->pluck('assignment_id')->all(),
            ...TransitionClaim::query()->whereIn('assignment_id', $ids)->pluck('assignment_id')->all(),
        ];

        return count(array_diff($ids, $known));
    }

    /**
     * Zugänge dieses Übertritts mit dem Stand aus Ident vergleichen: Fehlt die Zuweisung oder nennt sie etwas anderes, endet der Zugang. Ein
     * früheres Ende gilt, ein späteres nur nach einer Erneuerung ({@see TransitionAccesses::renewed()}). Was erst nach der Anfrage entstand, bleibt.
     *
     * @param  array<string, array{claim_id: string|null, function_role: string, scope: array<string, string>, valid_until: string}>  $assignments
     */
    public static function compare(TransitionScope $scope, array $assignments, CarbonInterface $asked): int
    {
        return DB::transaction(function () use ($scope, $assignments, $asked): int {
            if (TransitionScope::query()->whereKey($scope->id)->lockForUpdate()->first()?->state !== TransitionScope::OPEN) {
                return 0;
            }
            $ended = 0;
            $round = TransitionRound::query()->find($scope->transition_round_id);
            foreach (self::bindings($scope, $asked) as $binding) {
                [$function, $granted] = $binding instanceof TransitionLeadBinding
                    ? [AccessFunctions::LEAD, ['sending_organization' => $binding->municipality?->reference]]
                    : [AccessFunctions::TEACHER, ['transition_class' => $binding->scopeClass?->reference]];
                $assignment = $assignments[$binding->assignment_id] ?? null;
                if ($assignment === null || $assignment['function_role'] !== $function || $assignment['scope'] !== $granted) {
                    TransitionAccesses::endedInIdent($binding);
                    $ended++;
                } elseif ($assignment['valid_until'] < $binding->ends_on->toDateString()) {
                    TransitionAccesses::shortened($binding, $assignment['valid_until']);
                } elseif ($round !== null) {
                    TransitionAccesses::renewed($binding, $assignment['valid_until'], TransitionHandovers::lastDay($round));
                }
            }

            return $ended;
        });
    }

    /** @return list<TransitionLeadBinding|TransitionAssignmentBinding> */
    private static function bindings(TransitionScope $scope, CarbonInterface $before): array
    {
        return [
            ...TransitionLeadBinding::query()->whereHas('municipality', fn (Builder $q) => $q->where('transition_scope_id', $scope->id))->with('municipality')
                ->where('created_at', '<', $before)->orderBy('id')->get()->all(),
            ...TransitionAssignmentBinding::query()->whereHas('scopeClass', fn (Builder $q) => $q->where('transition_scope_id', $scope->id))->with('scopeClass')
                ->where('created_at', '<', $before)->orderBy('id')->get()->all(),
        ];
    }

    /**
     * Prüfkennzeichen zum Abgleich über einen zweiten Kanal (SP23, UT16), nur für die Rechteverwaltung: nie in Mail, Adresse, Protokoll oder Export.
     */
    public static function mark(string $transitionReference, string $claimId): string
    {
        $bits = '';
        foreach (str_split(substr(hash('sha256', 'eduksx-transition-check:v1:'.strtolower($transitionReference).':'.strtolower($claimId), true), 0, 5)) as $byte) {
            $bits .= sprintf('%08b', ord($byte));
        }
        $mark = implode('', array_map(fn (string $five): string => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[(int) bindec($five)], str_split($bits, 5)));

        return substr($mark, 0, 4).'-'.substr($mark, 4);
    }

    /** @return array{status: 'ok'|'warning'|'error', text: string}|null Zeile unter Administration › System */
    public static function check(): ?array
    {
        // ausgeschaltet oder ohne Token zählt alles, was Ident noch kennen kann: Erst danach darf das Token weg
        $sending = self::active();
        $waiting = $sending ? self::orphans()->where('attempts', '>', 0)->count() : TransitionClaim::query()->count();
        $bindings = $sending ? 0 : TransitionLeadBinding::query()->count() + TransitionAssignmentBinding::query()->count();
        if ($bindings > 0) {
            // Auflage 2123: Bestehende Zugänge gehen mit dem Ausschalten nicht weg
            return ['status' => 'warning', 'text' => "Ausgeschaltet oder gesperrt, aber EduKSX-Ident führt noch Zugänge: {$bindings}. Bitte unter «Zugänge im Übertritt» beenden oder den Übertritt abschliessen."
                .($waiting > 0 ? " Dazu offene Codes und Aufträge zum Beenden: {$waiting}." : '').' Das Token bis dahin stehen lassen.'];
        }
        if ($waiting > 0) {
            return ['status' => 'warning', 'text' => "Codes oder Zugänge, die EduKSX-Ident noch kennen kann und die dort zu löschen sind: {$waiting}. In der Registry gelten sie nicht mehr."
                .(TransitionReporting::allowed() && IdentAccessClient::configured() ? ' Das Token stehen lassen, bis diese Zeile verschwindet.' : ' Zurzeit geht nichts hinaus; Adresse und eigenes Token prüfen (EDUKSX_IDENT_URL, EDUKSX_IDENT_ASSIGNMENTS_TOKEN).')];
        }
        if (config('registry.ident_transitions.access') !== true) {
            return null;
        }
        $scopes = fn (): Builder => TransitionScope::query()->where('state', TransitionScope::OPEN)->whereNotNull('reported_at');
        $error = $scopes()->whereNotNull('access_error')->value('access_error');
        $unknown = (int) $scopes()->sum('access_unknown');

        return match (true) {
            ! TransitionReporting::wanted() => ['status' => 'error', 'text' => 'Eingeschaltet, aber ohne die Meldung der Übertritte (REGISTRY_IDENT_TRANSITIONS): Es gibt keine Zugänge.'],
            ! TransitionReporting::allowed() => ['status' => 'warning', 'text' => 'Eingeschaltet, aber mit echten Daten gesperrt, bis die rechtliche Prüfung vorliegt (REGISTRY_IDENT_TRANSITION_ACCESS).'],
            ! IdentAccessClient::configured() => ['status' => 'error', 'text' => 'Unvollständig eingerichtet: Adresse und ein eigenes, anderes Token als für die Meldung prüfen (EDUKSX_IDENT_URL, EDUKSX_IDENT_ASSIGNMENTS_TOKEN).'],
            $error !== null => ['status' => 'error', 'text' => 'Der tägliche Abgleich ist gescheitert: '.(IdentAccessClient::ERRORS[$error] ?? 'Ursache unbekannt').'. In EduKSX-Ident beendete Zugänge gelten hier vielleicht noch.'],
            $unknown > 0 => ['status' => 'warning', 'text' => "Zugänge, die nur EduKSX-Ident kennt: {$unknown}. In der Registry gelten sie nicht; die Rechteverwaltung beendet sie in EduKSX-Ident."],
            default => ['status' => 'ok', 'text' => 'eingeschaltet'],
        };
    }
}
