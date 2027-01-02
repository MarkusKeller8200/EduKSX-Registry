<?php

namespace App\Transition\Access;

use App\Jobs\SendTransitionCode;
use App\Mail\TeacherCodeMail;
use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\MunicipalityDelivery;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionAssignmentProposal;
use App\Models\TransitionClaim;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionLeadBinding;
use App\Models\TransitionLeadInvitation;
use App\Models\TransitionRound;
use App\Models\TransitionScope;
use App\Models\TransitionScopeClass;
use App\Models\TransitionScopeMunicipality;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Manual\ManualEntry;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Vorschläge der Leitung einer abgebenden Schulgemeinde (#510 Paket 6e, UT6): Sie schlägt erfasste Lehrpersonen ihrer Klassen vor, die
 * Schulverwaltung lehnt ab, sendet einen Link oder verfolgt weiter. Beim Weiterverfolgen liegt zuerst der Code bei EduKSX-Ident, dann geht die
 * Mail hinaus. Kein Aufruf an Ident in einer Transaktion; danach wird unter Sperre neu geprüft.
 *
 * Die Leitung erfährt nie, was aus einem Vorschlag wurde (Auflage 1537): Sie sieht nur, was offen ist, und jeder Vorschlag endet für sie gleich.
 */
final class TransitionProposals
{
    public const DAYS = 14;

    /** Höchstzahl versendeter Codes je Vorschlag (UT16) */
    public const MAX_CODES = 3;

    private const GONE = 'Der Vorschlag besteht nicht mehr. Bitte die Seite neu laden.';

    private const CHANGED = 'Der Eintrag wurde gerade bearbeitet. Bitte die Seite neu laden.';

    /** Seite der Schulverwaltung: auch nach dem Ausschalten, solange Vorschläge oder Einladungen offen sind, sonst liessen sie sich nicht zurückziehen. */
    public static function visible(): bool
    {
        return TransitionCodes::wanted() || TransitionAssignmentProposal::query()->where('expires_at', '>', now())->exists() || TransitionLeadInvitation::query()->where('expires_at', '>', now())->exists();
    }

    /**
     * Leitung schlägt vor. Der Ausgang ist immer derselbe, auch wenn schon ein Link, ein Zugang oder ein Vorschlag besteht: Das sieht nur die
     * Schulverwaltung.
     */
    public static function propose(User $user, MunicipalityDelivery $delivery, string $classId, string $teacherId): void
    {
        DB::transaction(function () use ($user, $delivery, $classId, $teacherId): void {
            // Reihenfolge der Sperren wie beim Erfassen
            $round = TransitionRound::query()->whereKey($delivery->transition_round_id)->sharedLock()->first();
            $locked = MunicipalityDelivery::query()->whereKey($delivery->id)->lockForUpdate()->first();
            if ($round === null || $locked === null || ! $locked->grants($user) || MunicipalityDeliveries::municipalityOf($user)?->id !== $locked->sending_municipality_id) {
                abort(404);
            }
            $class = ManualEntry::transitionClass($locked, $classId);
            $teacher = ManualEntry::teacher($locked, $teacherId);
            if (! TransitionClassTeacher::query()->where('transition_class_id', $class->id)->where('transition_teacher_id', $teacher->id)->exists()) {
                abort(404);
            }
            $scope = TransitionScope::query()->where('transition_round_id', $round->id)->where('state', TransitionScope::OPEN)->lockForUpdate()->first();
            $scopeClass = $scope === null ? null : TransitionScopeClass::query()->where('transition_scope_id', $scope->id)->where('transition_class_id', $class->id)->first();
            $lead = TransitionAccesses::lead($user, $round->id, $locked->sending_municipality_id);
            if ($scopeClass === null || $lead === null) {
                abort(404);
            }
            if (! $locked->isClosed()) {
                throw ValidationException::withMessages(['proposal' => 'Bitte zuerst die Lieferung abschliessen. Danach lassen sich Zugänge vorschlagen.']);
            }
            if ($teacher->departed_at !== null) {
                throw ValidationException::withMessages(['proposal' => 'Für diese Person haben Sie einen Austritt gemeldet.']);
            }
            TransitionScopeMunicipality::query()->whereKey($lead->transition_scope_municipality_id)->whereNull('proposed_at')->update(['proposed_at' => now()]);
            self::store($lead, $scopeClass, $teacher->id);
            SecurityLog::record('transition_access.proposed', Organization::id(), ['class_id' => $class->id, 'teacher_id' => $teacher->id]);
        });
    }

    private static function store(TransitionLeadBinding $lead, TransitionScopeClass $class, string $teacherId): void
    {
        $existing = self::of($class->transition_class_id, $teacherId)->lockForUpdate()->first();
        if ($existing !== null && $existing->expires_at->isPast()) {
            TransitionAccesses::endProposal($existing, TransitionAccesses::EXPIRED);
            $existing = null;
        }
        if ($existing === null) {
            (new TransitionAssignmentProposal)->forceFill([
                'transition_scope_class_id' => $class->id, 'transition_class_id' => $class->transition_class_id, 'transition_teacher_id' => $teacherId,
                'transition_lead_binding_id' => $lead->id, 'state' => TransitionAssignmentProposal::NEW, 'expires_at' => now()->addDays(self::DAYS),
            ])->save();
        } elseif ($existing->state !== TransitionAssignmentProposal::NEW && $existing->proposed_again_at === null) {
            $existing->forceFill(['proposed_again_at' => now()])->save();
        }
    }

    /**
     * Was für die Leitungen dieser Gemeinde offen ist, ohne Stand und Ausgang. Ein erneuter Vorschlag bleibt immer gleich lang offen, auch wenn
     * daneben schon ein Code mit früherer Frist läuft (Auflage 2125).
     *
     * @return array<string, true> Schlüssel «Klasse|Lehrperson»
     */
    public static function openFor(TransitionLeadBinding $lead): array
    {
        $open = [];
        $rows = TransitionAssignmentProposal::query()
            ->whereIn('transition_lead_binding_id', TransitionLeadBinding::query()->where('transition_scope_municipality_id', $lead->transition_scope_municipality_id)->select('id'))
            ->where(fn (Builder $q) => $q->where(fn (Builder $new) => $new->where('state', TransitionAssignmentProposal::NEW)->where('expires_at', '>', now()))
                ->orWhere('proposed_again_at', '>', now()->subDays(self::DAYS)))->toBase()
            ->get(['transition_class_id', 'transition_teacher_id']);
        foreach ($rows as $row) {
            $open[$row->transition_class_id.'|'.$row->transition_teacher_id] = true;
        }

        return $open;
    }

    /**
     * Offene Vorschläge eines Übertritts, für die Schulverwaltung.
     *
     * @return Builder<TransitionAssignmentProposal>
     */
    public static function inRound(TransitionRound $round): Builder
    {
        return TransitionAssignmentProposal::query()->where('expires_at', '>', now())
            ->whereIn('transition_class_id', TransitionClass::query()->where('transition_round_id', $round->id)->select('id'));
    }

    /**
     * Weshalb sich Vorschläge nicht weiterverfolgen lassen: Link oder Zugang bestehen schon (UT9), oder der Austritt ist gemeldet.
     *
     * @param  list<string>  $classIds
     * @return array<string, string> Schlüssel «Klasse|Lehrperson»
     */
    public static function blocked(array $classIds): array
    {
        $blocked = [];
        foreach ([
            'Diese Person hat für die Klasse einen gültigen persönlichen Link. Für einen Zugang über EduKSX-Ident den Link zuerst widerrufen.' => AccessLink::query()->whereNull('revoked_at')->where('expires_at', '>', now()),
            'Diese Person hat für die Klasse schon einen Zugang über EduKSX-Ident.' => TransitionAssignmentBinding::query(),
        ] as $text => $query) {
            foreach ($query->whereIn('transition_class_id', $classIds)->toBase()->get(['transition_class_id', 'transition_teacher_id']) as $row) {
                $blocked[$row->transition_class_id.'|'.$row->transition_teacher_id] = $text;
            }
        }
        $departed = TransitionClassTeacher::query()->whereIn('transition_class_id', $classIds)->whereIn('transition_teacher_id', TransitionTeacher::query()->whereNotNull('departed_at')->select('id'));
        foreach ($departed->toBase()->get(['transition_class_id', 'transition_teacher_id']) as $row) {
            $blocked[$row->transition_class_id.'|'.$row->transition_teacher_id] = TransitionDepartures::BLOCKED;
        }

        return $blocked;
    }

    public static function hasLink(string $classId, string $teacherId): bool
    {
        return AccessLink::query()->where('transition_class_id', $classId)->where('transition_teacher_id', $teacherId)->whereNull('revoked_at')->where('expires_at', '>', now())->exists();
    }

    /** Ablehnen; ein erneuter Vorschlag zu einem schon weiterverfolgten verschwindet nur für die Leitung. */
    public static function reject(TransitionAssignmentProposal $proposal): void
    {
        DB::transaction(function () use ($proposal): void {
            $locked = self::locked($proposal);
            if ($locked->state === TransitionAssignmentProposal::NEW) {
                TransitionAccesses::endProposal($locked, TransitionAccesses::REJECTED);

                return;
            }
            if ($locked->proposed_again_at === null) {
                self::deny(self::CHANGED);   // inzwischen weiterverfolgt: Der Code läuft, nur zurückziehen beendet ihn
            }
            $locked->forceFill(['proposed_again_at' => null])->save();
            SecurityLog::record('transition_access.proposal_again_rejected', Organization::id(),
                ['id' => $locked->id, 'class_id' => $locked->transition_class_id, 'teacher_id' => $locked->transition_teacher_id]);
        });
    }

    /** Zurückziehen nach dem Weiterverfolgen: Der Code wird bei Ident gelöscht, eine wartende Mail geht nicht mehr hinaus. */
    public static function withdraw(TransitionAssignmentProposal $proposal): void
    {
        $scope = TransitionScope::query()->whereKey(TransitionScopeClass::query()->whereKey($proposal->transition_scope_class_id)->value('transition_scope_id'))->first();
        $running = DB::transaction(function () use ($proposal): ?string {
            $locked = self::locked($proposal);
            if ($locked->state === TransitionAssignmentProposal::NEW) {
                throw ValidationException::withMessages(['proposal' => self::GONE]);
            }
            $claim = TransitionClaim::query()->find($locked->transition_claim_id);
            TransitionAccesses::endProposal($locked, TransitionAccesses::WITHDRAWN);
            if ($claim !== null) {
                if ($locked->state === TransitionAssignmentProposal::HANDED_OVER) {
                    $claim->forceFill(['end_assignment' => true])->save();   // in Ident vielleicht schon bestätigt: dann auch das beenden
                }
                TransitionCodes::release($claim);
            }

            return $locked->state === TransitionAssignmentProposal::HANDED_OVER ? $claim?->claim_id : null;
        });
        if ($running !== null && $scope !== null) {
            // Übergabe offen: gleich löschen, damit sie dort niemand mehr bestätigt; gelingt es nicht, folgt der nächste Lauf
            IdentAccessClient::deleteClaim($scope, $running);
        }
    }

    /**
     * Weiterverfolgen oder neuen Code senden (Auflage 1546): alten Code bei Ident löschen, Zuweisungen lesen, neuen hinterlegen, unter Sperre
     * erneut prüfen, Mail. Scheitert ein Schritt, bleibt der Vorschlag, und nichts geht hinaus. `$seen` ist die Zahl der Codes, die die
     * handelnde Person vor sich hatte: Haben zwei gleichzeitig geklickt, zählt nur der erste.
     */
    public static function pursue(TransitionAssignmentProposal $proposal, int $seen): void
    {
        $scope = TransitionScope::query()->whereKey(TransitionScopeClass::query()->whereKey($proposal->transition_scope_class_id)->value('transition_scope_id'))->first();
        if ($scope === null || ! TransitionCodes::active() || ! TransitionCodes::ready($scope)) {
            self::deny('EduKSX-Ident hat den aktuellen Stand der Klassen noch nicht bestätigt. Bitte später erneut versuchen.');
        }
        self::check($proposal, $seen);
        self::dropCode($scope, $proposal);
        // gilt die Leitung bei Ident noch? Endet sie, sind ihre Vorschläge danach gelöscht
        $compared = TransitionCodes::reconcileScope($scope);
        if (is_string($compared)) {
            self::denyIdent($compared);
        }
        self::check($proposal->fresh() ?? self::deny(self::GONE), $seen);
        $code = TransitionCodes::deposit($scope, $proposal->expires_at);
        if (is_string($code)) {
            self::denyIdent($code);
        }
        try {
            self::send($proposal, $code['claim'], $code['url'], $seen);
        } catch (ValidationException $e) {
            TransitionCodes::release($code['claim']);
            throw $e;
        }
    }

    /** Alten Code bei Ident löschen, samt offener Übergabe. Besteht dort schon eine Zuweisung daraus, gibt es keinen neuen. */
    public static function dropCode(TransitionScope $scope, TransitionAssignmentProposal|TransitionLeadInvitation $proposal): void
    {
        $claim = $proposal->transition_claim_id === null ? null : TransitionClaim::query()->find($proposal->transition_claim_id);
        if ($claim === null) {
            return;
        }
        TransitionCodes::release($claim);   // eine noch wartende Mail mit diesem Code geht ab jetzt nicht mehr hinaus
        $error = IdentAccessClient::deleteClaim($scope, $claim->claim_id);
        if ($error !== null) {
            self::denyIdent($error);
        }
        $assignments = IdentAccessClient::assignments($scope);
        if (is_string($assignments)) {
            self::denyIdent($assignments);
        }
        if (in_array($claim->claim_id, array_column($assignments, 'claim_id'), true)) {
            self::deny('Dazu besteht bei EduKSX-Ident schon ein bestätigter Zugang. Bitte die Rechteverwaltung informieren.');
        }
        DB::transaction(function () use ($proposal, $claim): void {
            $locked = $proposal->newQuery()->whereKey($proposal->id)->lockForUpdate()->first();
            if ($locked?->transition_claim_id !== $claim->id) {
                self::deny(self::CHANGED);
            }
            $locked->forceFill(['state' => TransitionAssignmentProposal::PURSUED, 'transition_claim_id' => null, 'mail_sent_at' => null, 'verified_by_id' => null,
                'verified_at' => null, 'handover_nonce' => null, 'handover_ends_at' => null] + ($locked instanceof TransitionLeadInvitation ? ['replaces_user_id' => null] : []))->save();
            $claim->delete();
        });
    }

    private static function send(TransitionAssignmentProposal $proposal, TransitionClaim $claim, string $url, int $seen): void
    {
        DB::transaction(function () use ($proposal, $claim, $url, $seen): void {
            // zuerst exklusiv: nie neben einem gleichzeitigen Link oder Abschluss (UT9)
            $round = TransitionRound::query()->whereKey(TransitionClass::query()->whereKey($proposal->transition_class_id)->value('transition_round_id'))->lockForUpdate()->first();
            $locked = self::locked($proposal);
            self::check($locked, $seen);
            $class = TransitionClass::query()->with(['school.municipality', 'teachers'])->find($locked->transition_class_id);
            $teacher = $class?->teachers->firstWhere('id', $locked->transition_teacher_id);
            if ($round === null || ! $round->isAccessible() || $class === null || $teacher === null || $locked->transition_claim_id !== null) {
                self::deny(self::GONE);
            }
            $first = $locked->state === TransitionAssignmentProposal::NEW;
            $locked->forceFill(['state' => TransitionAssignmentProposal::PURSUED, 'transition_claim_id' => $claim->id, 'codes_sent' => $locked->codes_sent + 1, 'mail_sent_at' => null])->save();
            $dispatch = EmailDispatch::query()->create([
                'transition_round_id' => $round->id,
                'message_type' => 'access_code',
                'recipient_email' => $teacher->email,
                'status' => 'queued',
            ]);
            SendTransitionCode::dispatch($dispatch->id, $dispatch->organization_id, $locked->id, $claim->id, (new TeacherCodeMail(
                trim($teacher->given_name.' '.$teacher->family_name),
                $class->name,
                $class->school->name,
                $class->school->municipality->name,
                $url,
                $locked->expires_at->format('d.m.Y, H:i').' Uhr',
            )))->afterCommit();
            SecurityLog::record($first ? 'transition_access.proposal_pursued' : 'transition_access.code_renewed', Organization::id(),
                ['id' => $locked->id, 'class_id' => $class->id, 'teacher_id' => $teacher->id, 'codes_sent' => $locked->codes_sent]);
        });
    }

    /** Vor jedem Schritt: Vorschlag offen, Leitung berechtigt, weder Link noch Zugang, nicht zu viele Codes. */
    private static function check(TransitionAssignmentProposal $proposal, int $seen): void
    {
        if ($proposal->codes_sent !== $seen) {
            self::deny(self::CHANGED);
        }
        if ($proposal->expires_at->isPast() || ! TransitionAccesses::usable(TransitionLeadBinding::query()->whereKey($proposal->transition_lead_binding_id))->exists()) {
            self::deny(self::GONE);
        }
        if ($proposal->codes_sent >= self::MAX_CODES) {
            self::deny('Für diesen Vorschlag sind schon drei Codes versendet. Bitte zurückziehen und einen persönlichen Link senden.');
        }
        $blocked = self::blocked([$proposal->transition_class_id])[$proposal->transition_class_id.'|'.$proposal->transition_teacher_id] ?? null;
        if ($blocked !== null) {
            self::deny($blocked);
        }
    }

    private static function locked(TransitionAssignmentProposal $proposal): TransitionAssignmentProposal
    {
        return TransitionAssignmentProposal::query()->whereKey($proposal->id)->lockForUpdate()->first() ?? self::deny(self::GONE);
    }

    /** @return Builder<TransitionAssignmentProposal> */
    private static function of(string $classId, string $teacherId): Builder
    {
        return TransitionAssignmentProposal::query()->where('transition_class_id', $classId)->where('transition_teacher_id', $teacherId);
    }

    public static function denyIdent(string $error): never
    {
        self::deny('Es ging nichts hinaus: '.(IdentAccessClient::ERRORS[$error] ?? 'EduKSX-Ident hat nicht geantwortet').'. Bitte später erneut versuchen.');
    }

    private static function deny(string $message): never
    {
        throw ValidationException::withMessages(['proposal' => $message]);
    }
}
