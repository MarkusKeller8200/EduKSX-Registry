<?php

namespace App\Transition\Access;

use App\Access\AccountRights;
use App\Access\RoleModel;
use App\Models\AccessLink;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionAssignmentProposal;
use App\Models\TransitionClaim;
use App\Models\TransitionLeadBinding;
use App\Models\TransitionLeadInvitation;
use App\Models\TransitionRound;
use App\Models\TransitionScope;
use App\Models\TransitionScopeClass;
use App\Models\TransitionScopeMunicipality;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Zugänge abgebender Schulgemeinden über EduKSX-Ident (#510 Paket 6, UT6, UT9): Regel «nie Link und Zuweisung zugleich» und das Ende von
 * Einladung, Vorschlag und Bindung. Die Datenbank löscht mit CASCADE nur als Auffangnetz; hier steht das Ende auch im Sicherheitsprotokoll,
 * nur mit IDs (Auflage 1541). Codes bleiben in `transition_claims`, bis Ident sie gelöscht hat.
 *
 * Reihenfolge der Sperren: Einschulung, Lieferung, Klasse, Lehrperson, Übertritt, dann Code, Vorschlag und Bindung.
 */
final class TransitionAccesses
{
    /** Ursachen im Sicherheitsprotokoll */
    public const CLOSED = 'closed';

    public const REMOVED = 'removed';

    public const EXPIRED = 'expired';

    public const RESTORED = 'restored';

    public const LINK_SENT = 'link_sent';

    public const EMAIL_CHANGED = 'email_changed';

    public const DETACHED = 'detached';

    public const ACCOUNT_DELETED = 'account_deleted';

    public const REJECTED = 'rejected';

    public const WITHDRAWN = 'withdrawn';

    /** Die abgebende Gemeinde hat den Austritt gemeldet. */
    public const DEPARTED = 'departed';

    /** Die Rechteverwaltung hat den Zugang beendet. */
    public const ENDED = 'ended';

    /** EduKSX-Ident führt die Zuweisung nicht mehr oder anders. */
    public const IDENT = 'ident';

    /**
     * Einzige Prüfung, ob eine Bindung gerade Zugang gibt (Auflage 2119): nicht gesperrt nach dem Zurückspielen einer Sicherung, nicht abgelaufen.
     *
     * @template T of Builder<covariant TransitionLeadBinding>|Builder<covariant TransitionAssignmentBinding>
     *
     * @param  T  $bindings
     * @return T
     */
    public static function usable(Builder $bindings): Builder
    {
        $bindings->whereNull('held_at')->where('ends_on', '>=', today()->toDateString());

        return $bindings;
    }

    /** Bindung dieser Person als Leitung der Gemeinde im offenen Übertritt, bei jeder Anfrage neu gelesen; sonst null. */
    public static function lead(User $user, string $roundId, string $municipalityId): ?TransitionLeadBinding
    {
        if (! TransitionCodes::active() || ! AccountRights::has($user, 'transition_proposals.write') || ! RoleModel::reachesRound($user, 'transition_proposals.write', $roundId)) {
            return null;
        }
        $scopes = TransitionScope::query()->where('transition_round_id', $roundId)->where('state', TransitionScope::OPEN)->select('id');

        return self::usable(TransitionLeadBinding::query())->where('user_id', $user->id)
            ->whereIn('transition_scope_municipality_id', TransitionScopeMunicipality::query()->whereIn('transition_scope_id', $scopes)->where('sending_municipality_id', $municipalityId)->select('id'))
            ->first();
    }

    /**
     * Seit dem ersten Vorschlag der Gemeinde ändert nur noch die Sekundarschule Klassen, Zuordnung und Adressen, unabhängig davon, was daraus
     * wurde (Auflage 1537). Das gilt auch, wenn die Lieferung wieder offen ist, und nach dem Wiederöffnen der Einschulung: Der Abschluss hat den
     * Vermerk gelöscht, und ohne ihn hinge die Sperre wieder an den Links.
     */
    public static function municipalityFixed(string $roundId, string $municipalityId): bool
    {
        if (TransitionCodes::wanted() && TransitionRound::query()->find($roundId)?->isReopened() === true) {
            return true;
        }

        return TransitionScopeMunicipality::query()->where('sending_municipality_id', $municipalityId)->whereNotNull('proposed_at')
            ->whereIn('transition_scope_id', TransitionScope::query()->where('transition_round_id', $roundId)->select('id'))->exists();
    }

    /** Warum darf für diese Lehrperson und Klasse kein Link hinaus? Unter exklusiver Sperre der Einschulung. */
    public static function linkProblem(string $classId, string $teacherId): ?string
    {
        if (TransitionDepartures::isReported($teacherId)) {
            return TransitionDepartures::BLOCKED;
        }
        if (self::teacher(TransitionAssignmentBinding::query(), $teacherId, $classId)->exists()) {
            return 'Diese Person hat für die Klasse einen Zugang über EduKSX-Ident. Bitte zuerst diesen Zugang beenden.';
        }

        return self::teacher(TransitionAssignmentProposal::query(), $teacherId, $classId)->where('state', '!=', TransitionAssignmentProposal::NEW)->where('expires_at', '>', now())->exists()
            ? 'Für diese Person läuft schon ein Vorschlag für einen Zugang über EduKSX-Ident. Bitte zuerst den Vorschlag zurückziehen.'
            : null;
    }

    /**
     * Klassen und Lehrpersonen mit Vorschlag oder Bindung, für den Sammelversand.
     *
     * @param  list<string>  $classIds
     * @return array<string, true> Schlüssel «Klasse|Lehrperson»
     */
    public static function taken(array $classIds): array
    {
        $taken = [];
        foreach ([TransitionAssignmentBinding::query(), TransitionAssignmentProposal::query()->where('expires_at', '>', now())] as $query) {
            foreach ($query->whereIn('transition_class_id', $classIds)->toBase()->get(['transition_class_id', 'transition_teacher_id']) as $row) {
                $taken[$row->transition_class_id.'|'.$row->transition_teacher_id] = true;
            }
        }

        return $taken;
    }

    /** Ein Link ist unterwegs: Ein noch nicht weiterverfolgter Vorschlag ist damit entschieden, ein verfallener ebenso. */
    public static function decidedByLink(string $classId, string $teacherId): void
    {
        self::end(self::teacher(TransitionAssignmentProposal::query(), $teacherId, $classId), self::LINK_SENT);
    }

    /** Neue Adresse: Offene Vorschläge enden samt Code, eine Bindung bleibt. */
    public static function emailChanged(string $teacherId): void
    {
        self::end(self::teacher(TransitionAssignmentProposal::query(), $teacherId), self::EMAIL_CHANGED);
    }

    public static function endProposal(TransitionAssignmentProposal $proposal, string $cause): void
    {
        self::end(TransitionAssignmentProposal::query()->whereKey($proposal->id), $cause);
    }

    public static function endInvitation(TransitionLeadInvitation $invitation, string $cause): void
    {
        self::end(TransitionLeadInvitation::query()->whereKey($invitation->id), $cause);
    }

    public static function detached(string $classId, string $teacherId): void
    {
        self::endAssignments(fn (Builder $q): Builder => self::teacher($q, $teacherId, $classId), self::DETACHED);
    }

    /** Kennung der Klasse gilt nicht mehr: weg, in einer anderen Gemeinde oder abgeschlossen. */
    public static function classEnded(TransitionScopeClass $class, string $cause): void
    {
        self::endAssignments(fn (Builder $q): Builder => $q->where('transition_scope_class_id', $class->id), $cause);
    }

    public static function municipalityEnded(TransitionScopeMunicipality $municipality, string $cause): void
    {
        self::end(TransitionLeadInvitation::query()->where('transition_scope_municipality_id', $municipality->id), $cause);
        TransitionLeadBinding::query()->where('transition_scope_municipality_id', $municipality->id)->orderBy('id')->get()
            ->each(fn (TransitionLeadBinding $binding) => self::endLead($binding, $cause));
    }

    /** Rolle der Leitung endet: Ihre unbestätigten Vorschläge gehen mit, Zugänge der Lehrpersonen bleiben (Auflage 1543). */
    public static function endLead(TransitionLeadBinding $binding, string $cause): void
    {
        DB::transaction(function () use ($binding, $cause): void {
            self::end(TransitionAssignmentProposal::query()->where('transition_lead_binding_id', $binding->id), $cause);
            self::end(TransitionLeadBinding::query()->whereKey($binding->id), $cause);
        });
    }

    /** EduKSX-Ident führt die Zuweisung nicht mehr: Der Zugang endet und lebt nie auf (Auflage 1539). */
    public static function endedInIdent(TransitionLeadBinding|TransitionAssignmentBinding $binding): void
    {
        $binding instanceof TransitionLeadBinding ? self::endLead($binding, self::IDENT) : self::end(TransitionAssignmentBinding::query()->whereKey($binding->id), self::IDENT);
    }

    /** Die Rechteverwaltung beendet einen einzelnen Zugang, in derselben Transaktion wie der Auftrag an EduKSX-Ident. */
    public static function endedByAdministration(TransitionLeadBinding|TransitionAssignmentBinding $binding): void
    {
        $binding instanceof TransitionLeadBinding ? self::endLead($binding, self::ENDED) : self::end(TransitionAssignmentBinding::query()->whereKey($binding->id), self::ENDED);
    }

    /** Nach dem Zurückspielen einer Sicherung einzeln bestätigt (Auflage 1516) */
    public static function released(TransitionLeadBinding|TransitionAssignmentBinding $binding): void
    {
        SecurityLog::record('transition_access.'.($binding instanceof TransitionLeadBinding ? 'lead' : 'teacher').'_released', Organization::id(), ['id' => $binding->id] + self::subject($binding));
    }

    /** EduKSX-Ident nennt ein früheres Ende: Es gilt. */
    public static function shortened(TransitionLeadBinding|TransitionAssignmentBinding $binding, string $endsOn): void
    {
        DB::transaction(function () use ($binding, $endsOn): void {
            if ($binding->newQuery()->whereKey($binding->id)->where('ends_on', '>', $endsOn)->update(['ends_on' => $endsOn]) === 0) {
                return;   // inzwischen beendet
            }
            SecurityLog::record('transition_access.'.($binding instanceof TransitionLeadBinding ? 'lead' : 'teacher').'_shortened', Organization::id(),
                ['id' => $binding->id, 'ends_on' => $endsOn] + self::subject($binding), actor: Actor::system());
        });
    }

    /**
     * In EduKSX-Ident erneuert (#1045, UT17): Das spätere Ende gilt. Nur ohne Organisation, solange der Zugang hier noch besteht, höchstens 90 Tage
     * ab heute und nie nach dem letzten Tag des Übertritts. Nennt Ident mehr als 90 Tage, gilt es nicht: Sonst verlängerte sich der Zugang täglich.
     * Eine Sperre nach dem Zurückspielen bleibt; nach einem Austritt gibt es den Zugang nicht mehr.
     */
    public static function renewed(TransitionLeadBinding|TransitionAssignmentBinding $binding, string $validUntil, string $last): void
    {
        $endsOn = min($validUntil, $last);
        if ($binding->anchored || $endsOn <= $binding->ends_on->toDateString() || $binding->ends_on->lt(today()) || $validUntil > today()->addDays(TransitionHandovers::DAYS_WITHOUT_ORGANIZATION)->toDateString()) {
            return;
        }
        DB::transaction(function () use ($binding, $endsOn): void {
            if ($binding->newQuery()->whereKey($binding->id)->where('ends_on', '<', $endsOn)->update(['ends_on' => $endsOn, 'renewal_reminded_at' => null]) === 0) {
                return;   // inzwischen beendet
            }
            SecurityLog::record('transition_access.'.($binding instanceof TransitionLeadBinding ? 'lead' : 'teacher').'_renewed', Organization::id(),
                ['id' => $binding->id, 'ends_on' => $endsOn] + self::subject($binding), actor: Actor::system());
        });
    }

    /** Täglich: verfallene Einladungen und Vorschläge löschen, Zugänge nach ihrem Enddatum beenden (Auflage 2118). Gibt die Anzahl zurück. */
    public static function prune(): int
    {
        $leads = TransitionLeadBinding::query()->where('ends_on', '<', today()->toDateString())->orderBy('id')->get();
        $leads->each(fn (TransitionLeadBinding $binding) => self::endLead($binding, self::EXPIRED));

        return $leads->count()
            + self::expireProposals()
            + self::end(TransitionLeadInvitation::query()->where('expires_at', '<=', now()), self::EXPIRED)
            + self::end(TransitionAssignmentBinding::query()->where('ends_on', '<', today()->toDateString()), self::EXPIRED);
    }

    /**
     * Verfallene Vorschläge löschen. Hat die Leitung inzwischen erneut vorgeschlagen, bleibt dieser Vorschlag ohne Code offen, so lange wie jeder
     * andere; sonst sähe sie am Zeitpunkt, dass schon ein Code unterwegs war (Auflage 2125).
     */
    private static function expireProposals(): int
    {
        return DB::transaction(function (): int {
            $again = TransitionAssignmentProposal::query()->where('expires_at', '<=', now())->where('proposed_again_at', '>', now()->subDays(TransitionProposals::DAYS))
                ->orderBy('id')->lockForUpdate()->get();
            $ended = self::end(TransitionAssignmentProposal::query()->where('expires_at', '<=', now()), self::EXPIRED);
            foreach ($again as $old) {
                (new TransitionAssignmentProposal)->forceFill([
                    'transition_scope_class_id' => $old->transition_scope_class_id, 'transition_class_id' => $old->transition_class_id,
                    'transition_teacher_id' => $old->transition_teacher_id, 'transition_lead_binding_id' => $old->transition_lead_binding_id,
                    'state' => TransitionAssignmentProposal::NEW, 'created_at' => $old->proposed_again_at, 'expires_at' => $old->proposed_again_at?->addDays(TransitionProposals::DAYS),
                ])->save();
            }

            return $ended;
        });
    }

    /** Konto wird gelöscht: Seine Zugänge enden mit Eintrag, ohne die Kennung des Kontos (Auflage 2120). */
    public static function accountDeleting(string $userId): void
    {
        TransitionLeadBinding::query()->where('user_id', $userId)->orderBy('id')->get()
            ->each(fn (TransitionLeadBinding $binding) => self::endLead($binding, self::ACCOUNT_DELETED));
        self::end(TransitionAssignmentBinding::query()->where('user_id', $userId), self::ACCOUNT_DELETED);
    }

    public static function teacherDeleting(string $teacherId): void
    {
        self::endAssignments(fn (Builder $q): Builder => self::teacher($q, $teacherId), self::REMOVED);
    }

    /**
     * Austritt (#1045): Vorschläge, Zugänge und persönliche Links dieser Lehrperson enden. Jeder Code ist auch auf eine Zuweisung zu prüfen: Eine
     * Übergabe lässt sich in EduKSX-Ident noch bestätigen, nachdem sie hier zurückgesetzt ist.
     */
    public static function departed(TransitionScope $scope, string $teacherId): void
    {
        // Vorschläge vor den Codes sperren, wie beim Zurückziehen und Neusenden: sonst warten beide aufeinander
        $claims = self::teacher(TransitionAssignmentProposal::query(), $teacherId)->orderBy('id')->lockForUpdate()->get()->pluck('transition_claim_id')->filter()->values()->all();
        TransitionClaim::query()->whereIn('id', $claims)->update(['end_assignment' => true, 'next_attempt_at' => null]);
        self::teacher(TransitionAssignmentBinding::query(), $teacherId)->orderBy('id')->get()
            ->each(fn (TransitionAssignmentBinding $binding) => TransitionCodes::endAssignment($scope, $binding->assignment_id));
        self::endAssignments(fn (Builder $q): Builder => self::teacher($q, $teacherId), self::DEPARTED);
        self::teacher(AccessLink::query(), $teacherId)->whereNull('revoked_at')->orderBy('id')->get()
            ->each(function (AccessLink $link): void {
                $link->forceFill(['revoked_at' => now()])->save();
                SecurityLog::record('invitation.revoked', Organization::id(), ['access_link_id' => $link->id]);
            });
    }

    /**
     * Nach dem Zurückspielen einer Sicherung (Auflage 1516): Offene Einladungen und Vorschläge löschen, auch nicht verfallene; Zugänge bleiben
     * gesperrt, bis die Rechteverwaltung jeden einzeln freigibt.
     */
    public static function hold(): void
    {
        DB::transaction(function (): void {
            self::end(TransitionAssignmentProposal::query(), self::RESTORED);
            self::end(TransitionLeadInvitation::query(), self::RESTORED);
            foreach ([TransitionLeadBinding::query(), TransitionAssignmentBinding::query()] as $query) {
                $query->update(['held_at' => now()]);
            }
        });
    }

    /** @param  \Closure(Builder<covariant Model>): Builder<covariant Model>  $which */
    private static function endAssignments(\Closure $which, string $cause): void
    {
        self::end($which(TransitionAssignmentProposal::query()), $cause);
        self::end($which(TransitionAssignmentBinding::query()), $cause);
    }

    /**
     * @template T of Builder<covariant Model>
     *
     * @param  T  $query
     * @return T
     */
    private static function teacher(Builder $query, string $teacherId, ?string $classId = null): Builder
    {
        $query->where('transition_teacher_id', $teacherId);
        if ($classId !== null) {
            $query->where('transition_class_id', $classId);
        }

        return $query;
    }

    /** @param  Builder<covariant Model>  $query */
    private static function end(Builder $query, string $cause): int
    {
        return DB::transaction(function () use ($query, $cause): int {
            $rows = $query->orderBy('id')->lockForUpdate()->get();
            foreach ($rows as $row) {
                $row->delete();
                SecurityLog::record('transition_access.'.self::event($row), Organization::id(), ['id' => $row->getKey(), 'cause' => $cause] + self::subject($row),
                    actor: in_array($cause, [self::EXPIRED, self::RESTORED, self::IDENT], true) ? Actor::system() : null);
            }

            return $rows->count();
        });
    }

    private static function event(Model $row): string
    {
        return match (true) {
            $row instanceof TransitionLeadInvitation => 'invitation_ended',
            $row instanceof TransitionAssignmentProposal => 'proposal_ended',
            $row instanceof TransitionLeadBinding => 'lead_ended',
            default => 'teacher_ended',
        };
    }

    /** @return array<string, string|null> */
    private static function subject(Model $row): array
    {
        return match (true) {
            $row instanceof TransitionAssignmentProposal => ['class_id' => $row->transition_class_id, 'teacher_id' => $row->transition_teacher_id],
            $row instanceof TransitionAssignmentBinding => ['class_id' => $row->transition_class_id, 'teacher_id' => $row->transition_teacher_id, 'assignment_id' => $row->assignment_id],
            $row instanceof TransitionLeadBinding => ['municipality_id' => self::municipalityId($row->transition_scope_municipality_id), 'assignment_id' => $row->assignment_id],
            $row instanceof TransitionLeadInvitation => ['municipality_id' => self::municipalityId($row->transition_scope_municipality_id)],
            default => [],
        };
    }

    /** Bleibende Kennung der Gemeinde: Jene im Übertritt verschwindet mit dem Abschluss. */
    private static function municipalityId(string $scopeMunicipalityId): ?string
    {
        return TransitionScopeMunicipality::query()->find($scopeMunicipalityId)?->sending_municipality_id;
    }
}
