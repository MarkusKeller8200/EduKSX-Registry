<?php

namespace App\Transition\Access;

use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionAssignmentProposal;
use App\Models\TransitionLeadBinding;
use App\Models\TransitionLeadInvitation;
use App\Models\TransitionScopeClass;
use App\Models\TransitionScopeMunicipality;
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

    /** EduKSX-Ident führt die Zuweisung nicht mehr oder anders. */
    public const IDENT = 'ident';

    /** Warum darf für diese Lehrperson und Klasse kein Link hinaus? Unter exklusiver Sperre der Einschulung. */
    public static function linkProblem(string $classId, string $teacherId): ?string
    {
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

    /** Täglich: verfallene Einladungen und Vorschläge löschen, Zugänge nach ihrem Enddatum beenden (Auflage 2118). Gibt die Anzahl zurück. */
    public static function prune(): int
    {
        $leads = TransitionLeadBinding::query()->where('ends_on', '<', today()->toDateString())->orderBy('id')->get();
        $leads->each(fn (TransitionLeadBinding $binding) => self::endLead($binding, self::EXPIRED));

        return $leads->count()
            + self::end(TransitionAssignmentProposal::query()->where('expires_at', '<=', now()), self::EXPIRED)
            + self::end(TransitionLeadInvitation::query()->where('expires_at', '<=', now()), self::EXPIRED)
            + self::end(TransitionAssignmentBinding::query()->where('ends_on', '<', today()->toDateString()), self::EXPIRED);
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
     * Nach dem Zurückspielen einer Sicherung (Auflage 1516): Offene Einladungen und Vorschläge löschen, auch nicht verfallene; Zugänge bleiben
     * gesperrt, bis die Schulverwaltung jeden einzeln bestätigt.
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
