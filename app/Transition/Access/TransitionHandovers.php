<?php

namespace App\Transition\Access;

use App\Access\AccessFunctions;
use App\Access\RoleModel;
use App\Models\SendingMunicipality;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionAssignmentProposal;
use App\Models\TransitionClaim;
use App\Models\TransitionClass;
use App\Models\TransitionLeadBinding;
use App\Models\TransitionLeadInvitation;
use App\Models\TransitionRound;
use App\Models\TransitionScope;
use App\Models\TransitionScopeClass;
use App\Models\TransitionScopeMunicipality;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Support\Organization;
use App\Transition\TransitionTokens;
use Carbon\CarbonInterface;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Zugänge im Übertritt vergeben, übernehmen und beenden (#510 Pakete 6f und 6h, UT14, UT16, IA13): Die Rechteverwaltung übergibt je Lehrperson
 * oder Leitung einen Eintrag an EduKSX-Ident und bestätigt ihn dort. Ein Zugang entsteht hier nur, wenn die Registry die Zuweisung selbst bei Ident liest, nie aus Angaben
 * der Rückkehr. Kein Aufruf an Ident in einer Transaktion; danach wird unter Sperre neu geprüft.
 */
final class TransitionHandovers
{
    /** Kennung der Übergabe, nur in der Sitzung der handelnden Person (UT16) */
    private const SESSION = 'transition_handover';

    private const MINUTES = 10;

    /** So lange muss der Vorschlag noch gelten, damit er nicht während der Bestätigung verfällt. */
    private const RESERVE_MINUTES = 15;

    /** Ungleiche Uhren: Erst so lange nach dem Ablauf gilt eine Übergabe als nicht bestätigt. */
    private const GRACE_MINUTES = 5;

    /** Die Rechteverwaltung bestätigt, dass die Leitung kein bisheriges Konto hat. */
    public const NO_ACCOUNT = 'none';

    /** Ohne Organisation in Ident gilt ein Zugang höchstens so lange ab der Bestätigung (UT17). */
    public const DAYS_WITHOUT_ORGANIZATION = 90;

    private const NOT_SELF = 'Den eigenen Zugang bestätigt immer eine andere Person.';

    private const CHANGED = 'Der Eintrag wurde inzwischen bearbeitet. Bitte die Seite neu laden.';

    /** Seite der Rechteverwaltung: auch nach dem Ausschalten, solange Zugänge bestehen, sonst liessen sie sich nicht beenden. */
    public static function visible(): bool
    {
        return TransitionCodes::wanted() || TransitionAssignmentBinding::query()->exists() || TransitionLeadBinding::query()->exists();
    }

    /**
     * Einen eingelösten Code an Ident übergeben. `$mark` ist das Prüfkennzeichen, das die handelnde Person mit der Lehrperson oder Leitung
     * verglichen hat: Ging inzwischen ein neuer Code hinaus, gilt der Vergleich nicht mehr (Auflage 1546). `$replaces` nennt bei einer Leitung ihr
     * bisheriges Konto in der Registry, `none`, wenn sie keines hat (Auflage 1545).
     *
     * @return string Adresse der Bestätigungsseite von Ident
     */
    public static function start(User $user, TransitionAssignmentProposal|TransitionLeadInvitation $proposal, string $mark, Session $session, ?string $replaces = null): string
    {
        self::assertViaIdent($user);
        $scope = self::scopeOf($proposal);
        if ($scope === null || ! TransitionCodes::active() || ! TransitionCodes::ready($scope)) {
            self::deny('EduKSX-Ident hat den aktuellen Stand der Klassen noch nicht bestätigt. Bitte später erneut versuchen.');
        }
        // gilt die Leitung dort noch, ist der Code eingelöst, besteht schon eine Zuweisung daraus?
        $compared = TransitionCodes::reconcileScope($scope);
        if (is_string($compared)) {
            self::denyIdent($compared);
        }
        $claim = $proposal->fresh(['claim'])->claim ?? self::deny(self::CHANGED);
        if (($compared['claims'][$claim->claim_id] ?? false) !== true) {
            self::deny('Der Code ist noch nicht eingelöst. Der Zugang lässt sich erst danach bestätigen.');
        }
        if (! hash_equals(TransitionCodes::mark($scope->reference, $claim->claim_id), $mark)) {
            self::deny('Zu dieser Person gehört inzwischen ein anderes Kennzeichen. Bitte neu vergleichen.');
        }
        $nonce = (string) Str::uuid();
        ['entry' => $entry, 'before' => $before] = $proposal instanceof TransitionLeadInvitation
            ? self::prepareLead($user, $proposal, $claim, $nonce, $replaces) : self::prepare($user, $proposal, $claim, $nonce);
        $answer = IdentAccessClient::handOver($scope, $nonce, $entry);
        if (is_string($answer)) {
            self::reopen($proposal, $nonce, $before);
            self::denyIdent($answer);
        }
        // zurückgezogen oder neu übergeben, während Ident antwortete: Diese Übergabe führt nirgends hin
        $kept = $proposal->newQuery()->whereKey($proposal->id)->where('handover_nonce', $nonce)
            ->update(['handover_ends_at' => $answer['expires_at']->setTimezone((string) config('app.timezone'))]);
        if ($kept === 0) {
            self::deny(self::CHANGED);
        }
        $session->put(self::SESSION, ['transfer' => $answer['transfer_id'], 'lead' => $proposal instanceof TransitionLeadInvitation, 'proposal' => $proposal->id, 'nonce' => $nonce, 'until' => now()->addMinutes(self::MINUTES)->getTimestamp()]);

        return $answer['confirmation_url'];
    }

    /**
     * Unter exklusiver Sperre der Einschulung: Vorschlag, Link, Zugang und Übertritt erneut prüfen, dann den Einmalwert speichern, bevor Ident
     * davon weiss.
     *
     * @return array{entry: array{claim_id: string, function_role: string, scope: array<string, string>, sending_organization: string, valid_until: string, anchor_organization_id?: string}, before: array<string, mixed>}
     */
    private static function prepare(User $user, TransitionAssignmentProposal $proposal, TransitionClaim $claim, string $nonce): array
    {
        return DB::transaction(function () use ($user, $proposal, $claim, $nonce): array {
            $round = self::lockRound($proposal->transition_class_id);
            $scope = self::scopeOf($proposal, lock: true);
            $locked = TransitionAssignmentProposal::query()->with('teacher')->whereKey($proposal->id)->lockForUpdate()->first();
            if ($round === null || $locked === null || $locked->transition_claim_id !== $claim->id || ! TransitionCodes::ready($scope?->setRelation('round', $round))) {
                self::deny(self::CHANGED);
            }
            if ($locked->expires_at->lessThan(now()->addMinutes(self::RESERVE_MINUTES))) {
                self::deny('Der Vorschlag verfällt gleich. Die Schulgemeinde kann die Person danach erneut vorschlagen.');
            }
            if (! TransitionAccesses::usable(TransitionLeadBinding::query()->whereKey($locked->transition_lead_binding_id))->exists()) {
                self::deny('Die Leitung, die diese Person vorgeschlagen hat, hat zurzeit keinen Zugang.');
            }
            if (TransitionTeacher::normalizeEmail((string) $user->email) === $locked->teacher->email_normalized) {
                self::deny(self::NOT_SELF);
            }
            self::assertFree($locked);
            $last = self::lastDay($round);
            $municipality = self::sendingMunicipality($locked->transition_scope_class_id);
            if ($municipality === null || $last < today()->toDateString()) {
                self::deny(self::CHANGED);
            }
            $organization = self::organizationOf($municipality);
            $before = self::running($locked);
            $locked->forceFill(['state' => TransitionAssignmentProposal::HANDED_OVER, 'anchored' => $organization !== null, 'handover_nonce' => $nonce, 'handover_ends_at' => now()->addMinutes(self::MINUTES),
                'verified_by_id' => $user->id, 'verified_at' => now()])->save();
            SecurityLog::record('transition_access.teacher_handed_over', Organization::id(), ['id' => $locked->id, 'class_id' => $locked->transition_class_id, 'teacher_id' => $locked->transition_teacher_id]);

            return ['entry' => ['claim_id' => $claim->claim_id] + self::granted($locked->transition_scope_class_id) + self::terms($municipality, $organization, $last), 'before' => $before];
        });
    }

    /**
     * Wie {@see prepare()}, für die eingeladene Leitung: ganze abgebende Gemeinde, nie eine Klasse. Ihr bisheriges Konto nennt die Rechteverwaltung;
     * jenes mit der eingeladenen Adresse erkennt die Registry selbst.
     *
     * @return array{entry: array{claim_id: string, function_role: string, scope: array<string, string>, sending_organization: string, valid_until: string, anchor_organization_id?: string}, before: array<string, mixed>}
     */
    private static function prepareLead(User $user, TransitionLeadInvitation $invitation, TransitionClaim $claim, string $nonce, ?string $replaces): array
    {
        return DB::transaction(function () use ($user, $invitation, $claim, $nonce, $replaces): array {
            $round = self::lockRoundOf($invitation);
            $scope = self::scopeOf($invitation, lock: true);
            $locked = TransitionLeadInvitation::query()->with('municipality')->whereKey($invitation->id)->lockForUpdate()->first();
            if ($round === null || $locked === null || $locked->transition_claim_id !== $claim->id || ! TransitionCodes::ready($scope?->setRelation('round', $round))) {
                self::deny(self::CHANGED);
            }
            if ($locked->expires_at->lessThan(now()->addMinutes(self::RESERVE_MINUTES))) {
                self::deny('Die Einladung verfällt gleich. Bitte die Person danach neu einladen.');
            }
            if (Str::lower((string) $user->email) === $locked->email) {
                self::deny(self::NOT_SELF);
            }
            $last = self::lastDay($round);
            if ($last < today()->toDateString()) {
                self::deny(self::CHANGED);
            }
            $accounts = LeadAccounts::candidates($locked->municipality->sending_municipality_id);
            $same = $accounts->first(fn (User $account): bool => Str::lower($account->email) === $locked->email);
            $named = $replaces === null || $replaces === self::NO_ACCOUNT ? null : $accounts->firstWhere('id', $replaces);
            if ($accounts->isNotEmpty() && ($replaces === null || ($replaces !== self::NO_ACCOUNT && $named === null))) {
                self::deny('Bitte angeben, ob diese Person in der Registry schon ein Konto hat.', 'replaces');
            }
            if ($same !== null && $named?->id !== $same->id) {
                self::deny('Das Konto mit der eingeladenen Adresse gehört dieser Person. Bitte dieses wählen.', 'replaces');
            }
            $organization = self::organizationOf($locked->municipality);
            $before = self::running($locked);
            $locked->forceFill(['state' => TransitionLeadInvitation::HANDED_OVER, 'anchored' => $organization !== null, 'handover_nonce' => $nonce, 'handover_ends_at' => now()->addMinutes(self::MINUTES),
                'verified_by_id' => $user->id, 'verified_at' => now(), 'replaces_user_id' => $named?->id])->save();
            SecurityLog::record('transition_access.lead_handed_over', Organization::id(), ['id' => $locked->id, 'municipality_id' => $locked->municipality->sending_municipality_id, 'account_named' => $named !== null]);

            return ['entry' => ['claim_id' => $claim->claim_id] + self::grantedLead($locked->municipality) + self::terms($locked->municipality, $organization, $last), 'before' => $before];
        });
    }

    /**
     * Läuft schon eine Übergabe, gilt sie weiter, falls die neue Ident nicht erreicht.
     *
     * @return array<string, mixed>
     */
    private static function running(TransitionAssignmentProposal|TransitionLeadInvitation $locked): array
    {
        return $locked->handover_ends_at?->isFuture() === true
            ? array_intersect_key($locked->getAttributes(), array_flip(['state', 'handover_nonce', 'handover_ends_at', 'verified_by_id', 'verified_at', 'replaces_user_id', 'anchored'])) : [];
    }

    /**
     * Rückkehr von Ident: Nur mit genau der Kennung aus dieser Sitzung, danach gelöscht. Das Ergebnis liest die Registry selbst.
     *
     * @return array{done: bool, text: string}
     */
    public static function returned(Session $session, mixed $transferId): array
    {
        $kept = $session->get(self::SESSION);
        if (! is_array($kept) || ! is_string($transferId) || ! hash_equals((string) ($kept['transfer'] ?? ''), strtolower($transferId))) {
            return ['done' => false, 'text' => 'Diese Rückkehr gehört zu keiner Übergabe in dieser Sitzung. Der Stand steht unten.'];
        }
        $session->forget(self::SESSION);
        $lead = ($kept['lead'] ?? false) === true;
        $proposal = ($lead ? TransitionLeadInvitation::query() : TransitionAssignmentProposal::query())->with('claim')->whereKey($kept['proposal'] ?? null)->first();
        $scope = $proposal === null ? null : self::scopeOf($proposal);
        if ((int) ($kept['until'] ?? 0) < now()->getTimestamp() || $scope === null || $proposal->handover_nonce !== ($kept['nonce'] ?? null)) {
            return ['done' => false, 'text' => 'Diese Übergabe gilt nicht mehr. Der Stand steht unten.'];
        }
        $compared = TransitionCodes::reconcileScope($scope);
        if (is_string($compared)) {
            return ['done' => false, 'text' => 'Das Ergebnis liess sich nicht lesen: '.IdentAccessClient::ERRORS[$compared].'. Es wird beim nächsten Öffnen dieser Seite geholt.'];
        }
        $assigned = in_array($proposal->claim?->claim_id, $compared['assigned'], true);
        // übernommen heisst bei der Leitung: Die Einladung ist weg, und die Gemeinde hat seither einen Zugang
        $started = $proposal instanceof TransitionLeadInvitation
            ? $assigned && $proposal->fresh() === null && TransitionLeadBinding::query()->where('transition_scope_municipality_id', $proposal->transition_scope_municipality_id)
                ->where('created_at', '>=', $proposal->verified_at)->exists()
            : TransitionAssignmentBinding::query()->where('transition_class_id', $proposal->transition_class_id)->where('transition_teacher_id', $proposal->transition_teacher_id)->exists();
        if (! $started && $assigned) {
            return ['done' => false, 'text' => 'In EduKSX-Ident ist ein Zugang entstanden, der in der Registry nicht gilt, zum Beispiel weil die Person inzwischen einen persönlichen Link hat. Bitte beenden Sie ihn in EduKSX-Ident.'];
        }
        if (! $started) {
            self::reopen($proposal, (string) $kept['nonce']);
        }

        return $started ? ['done' => true, 'text' => 'Der Zugang ist bestätigt.']
            : ['done' => false, 'text' => 'Es ist kein Zugang entstanden. Haben Sie abgebrochen, können Sie die Person erneut übergeben. Hat EduKSX-Ident den Eintrag abgewiesen, braucht die Person einen neuen Code.'];
    }

    /**
     * Bestätigte Übergaben übernehmen, abgelaufene zurücksetzen; bei der Rückkehr, beim Öffnen der Seite und täglich. Übernommen wird nur, was die
     * Registry selbst übergeben hat und was in Rolle und Klasse oder Gemeinde genau stimmt. Alles andere gilt hier nicht und erscheint als «nur in
     * EduKSX-Ident bekannt».
     *
     * @param  array<string, array{claim_id: string|null, function_role: string, scope: array<string, string>, valid_until: string}>  $assignments
     */
    public static function adopt(TransitionScope $scope, array $assignments, CarbonInterface $asked): int
    {
        $started = 0;
        $byClaim = [];
        foreach ($assignments as $id => $assignment) {
            if ($assignment['claim_id'] !== null) {
                $byClaim[$assignment['claim_id']] = ['id' => $id] + $assignment;
            }
        }
        $open = [
            ...TransitionLeadInvitation::query()->where('state', TransitionLeadInvitation::HANDED_OVER)->with('claim')
                ->whereIn('transition_scope_municipality_id', TransitionScopeMunicipality::query()->where('transition_scope_id', $scope->id)->select('id'))->orderBy('id')->get()->all(),
            ...TransitionAssignmentProposal::query()->where('state', TransitionAssignmentProposal::HANDED_OVER)->with('claim')
                ->whereIn('transition_scope_class_id', TransitionScopeClass::query()->where('transition_scope_id', $scope->id)->select('id'))->orderBy('id')->get()->all(),
        ];
        foreach ($open as $proposal) {
            $assignment = $byClaim[$proposal->claim?->claim_id] ?? null;
            if ($assignment !== null) {
                $started += ($proposal instanceof TransitionLeadInvitation ? self::takeLead($proposal, $assignment) : self::take($proposal, $assignment)) ? 1 : 0;
            } elseif ($proposal->handover_ends_at?->addMinutes(self::GRACE_MINUTES)->lessThan($asked) === true) {
                self::reopen($proposal, (string) $proposal->handover_nonce);
            }
        }

        return $started;
    }

    /** @param  array{id: string, claim_id: string|null, function_role: string, scope: array<string, string>, valid_until: string}  $assignment */
    private static function take(TransitionAssignmentProposal $proposal, array $assignment): bool
    {
        return DB::transaction(function () use ($proposal, $assignment): bool {
            $round = self::lockRound($proposal->transition_class_id);
            $scope = self::scopeOf($proposal, lock: true);
            $locked = TransitionAssignmentProposal::query()->whereKey($proposal->id)->lockForUpdate()->first();
            if ($round === null || $locked === null || $locked->transition_claim_id !== $proposal->transition_claim_id || $locked->state !== TransitionAssignmentProposal::HANDED_OVER
                || $scope?->state !== TransitionScope::OPEN || ! $round->isAccessible() || $round->isReopened() || $round->isHeld()) {
                return false;
            }
            if (['function_role' => $assignment['function_role'], 'scope' => $assignment['scope']] !== self::granted($locked->transition_scope_class_id)) {
                return false;
            }
            $claim = TransitionClaim::query()->find($locked->transition_claim_id);
            // nie neben einem Link (UT9): kein Zugang, die Rechteverwaltung beendet die Zuweisung in Ident
            $blocked = TransitionProposals::blocked([$locked->transition_class_id])[$locked->transition_class_id.'|'.$locked->transition_teacher_id] ?? null;
            $verifiedBy = $locked->verified_by_id;
            if ($blocked !== null) {
                TransitionAccesses::endProposal($locked, TransitionAccesses::LINK_SENT);
            } else {
                $binding = new TransitionAssignmentBinding;
                $binding->forceFill([
                    'transition_scope_class_id' => $locked->transition_scope_class_id, 'transition_class_id' => $locked->transition_class_id, 'transition_teacher_id' => $locked->transition_teacher_id,
                    'assignment_id' => $assignment['id'], 'anchored' => $locked->anchored, 'ends_on' => self::endsOn($locked, $assignment['valid_until'], $round),
                ])->save();
                $locked->delete();
                SecurityLog::record('transition_access.teacher_started', Organization::id(), ['id' => $binding->id, 'class_id' => $binding->transition_class_id,
                    'teacher_id' => $binding->transition_teacher_id, 'assignment_id' => $binding->assignment_id, 'verified_by_id' => $verifiedBy, 'ends_on' => $binding->ends_on->toDateString()]);
            }
            if ($claim !== null) {
                TransitionCodes::release($claim);
            }

            return $blocked === null;
        });
    }

    /**
     * Zugang der Leitung beginnt: Bindung anlegen und in derselben Transaktion ihr bisheriges Konto sperren, damit nie beide gelten (Auflage 1545).
     *
     * @param  array{id: string, claim_id: string|null, function_role: string, scope: array<string, string>, valid_until: string}  $assignment
     */
    private static function takeLead(TransitionLeadInvitation $invitation, array $assignment): bool
    {
        return DB::transaction(function () use ($invitation, $assignment): bool {
            $round = self::lockRoundOf($invitation);
            $scope = self::scopeOf($invitation, lock: true);
            $locked = TransitionLeadInvitation::query()->with('municipality')->whereKey($invitation->id)->lockForUpdate()->first();
            if ($round === null || $locked === null || $locked->transition_claim_id !== $invitation->transition_claim_id || $locked->state !== TransitionLeadInvitation::HANDED_OVER
                || $scope?->state !== TransitionScope::OPEN || ! $round->isAccessible() || $round->isReopened() || $round->isHeld()
                || ['function_role' => $assignment['function_role'], 'scope' => $assignment['scope']] !== self::grantedLead($locked->municipality)) {
                return false;
            }
            $municipalityId = $locked->municipality->sending_municipality_id;
            $binding = new TransitionLeadBinding;
            $binding->forceFill(['transition_scope_municipality_id' => $locked->transition_scope_municipality_id, 'assignment_id' => $assignment['id'],
                'anchored' => $locked->anchored, 'ends_on' => self::endsOn($locked, $assignment['valid_until'], $round)])->save();
            $retired = LeadAccounts::retireLocal($locked, $municipalityId);
            $claim = TransitionClaim::query()->find($locked->transition_claim_id);
            $verifiedBy = $locked->verified_by_id;
            $locked->delete();
            SecurityLog::record('transition_access.lead_started', Organization::id(), ['id' => $binding->id, 'municipality_id' => $municipalityId, 'assignment_id' => $binding->assignment_id,
                'verified_by_id' => $verifiedBy, 'replaced' => count($retired), 'ends_on' => $binding->ends_on->toDateString()]);
            if ($claim !== null) {
                TransitionCodes::release($claim);
            }

            return true;
        });
    }

    /**
     * Übergabe ohne Ergebnis: zurück zu «weiterverfolgt», der Vergleich ist neu zu machen. Lief davor schon eine Übergabe, gilt diese weiter:
     * Vielleicht wird sie in Ident noch bestätigt.
     *
     * @param  array<string, mixed>  $before
     */
    private static function reopen(TransitionAssignmentProposal|TransitionLeadInvitation $proposal, string $nonce, array $before = []): void
    {
        $proposal->newQuery()->whereKey($proposal->id)->where('handover_nonce', $nonce)->toBase()->update($before + ($proposal instanceof TransitionLeadInvitation ? ['replaces_user_id' => null] : []) + ['state' => TransitionAssignmentProposal::PURSUED,
            'handover_nonce' => null, 'handover_ends_at' => null, 'verified_by_id' => null, 'verified_at' => null, 'updated_at' => now()]);
    }

    /** Abgelaufene Kennung einer Übergabe aus der Sitzung nehmen (Auflage 2132) */
    public static function forgetExpired(Session $session): void
    {
        $kept = $session->get(self::SESSION);
        if (is_array($kept) && (int) ($kept['until'] ?? 0) < now()->getTimestamp()) {
            $session->forget(self::SESSION);
        }
    }

    /** Zugang beenden: hier sofort, bei Ident mit dem nächsten Lauf, bis es gelingt (UT16). */
    public static function end(TransitionLeadBinding|TransitionAssignmentBinding $binding): void
    {
        DB::transaction(function () use ($binding): void {
            $scope = self::scopeOf($binding, lock: true);
            $locked = $binding->newQuery()->whereKey($binding->id)->lockForUpdate()->first();
            if ($scope === null || $locked === null) {
                return;   // schon beendet
            }
            if ($scope->state === TransitionScope::OPEN) {
                TransitionCodes::endAssignment($scope, $locked->assignment_id);
            }
            TransitionAccesses::endedByAdministration($locked);
        });
    }

    /** Nach dem Zurückspielen einer Sicherung (Auflage 1516): Dieser eine Zugang gilt wieder, wenn Ident ihn noch führt. */
    public static function release(User $user, TransitionLeadBinding|TransitionAssignmentBinding $binding): void
    {
        self::assertViaIdent($user);
        $scope = self::scopeOf($binding);
        if ($scope === null || ! TransitionCodes::active() || ! TransitionCodes::ready($scope)) {
            self::deny('Bitte zuerst den Stand der Einschulung bestätigen und warten, bis EduKSX-Ident ihn übernommen hat.');
        }
        $compared = TransitionCodes::reconcileScope($scope);
        if (is_string($compared)) {
            self::denyIdent($compared);
        }
        DB::transaction(function () use ($user, $binding, $scope): void {
            $round = TransitionRound::query()->whereKey($scope->transition_round_id)->lockForUpdate()->first();
            $locked = $binding->newQuery()->whereKey($binding->id)->lockForUpdate()->first();
            if ($locked === null) {
                self::deny('EduKSX-Ident führt diesen Zugang nicht mehr. Er ist beendet.');
            }
            if ($round === null || $round->isHeld()) {
                self::deny('Die Einschulung ist inzwischen wieder gesperrt.');
            }
            // nie für sich selbst (Auflage 2131), auch vor der ersten Anmeldung: Ident fragt hier nicht nach
            if ($locked instanceof TransitionLeadBinding && $locked->user_id === null) {
                self::deny('Diese Leitung hat sich noch nie angemeldet. Bitte den Zugang beenden und die Person neu einladen.');
            }
            if ($locked->user_id === $user->id || ($locked instanceof TransitionAssignmentBinding
                && TransitionTeacher::query()->whereKey($locked->transition_teacher_id)->value('email_normalized') === TransitionTeacher::normalizeEmail((string) $user->email))) {
                self::deny(self::NOT_SELF);
            }
            if ($locked instanceof TransitionAssignmentBinding && TransitionProposals::hasLink($locked->transition_class_id, $locked->transition_teacher_id)) {
                self::deny('Diese Person hat für die Klasse einen gültigen persönlichen Link. Bitte zuerst den Link widerrufen oder diesen Zugang beenden.');
            }
            if ($locked->held_at !== null) {
                $locked->forceFill(['held_at' => null])->save();
                TransitionAccesses::released($locked);
            }
        });
    }

    /** Letzter Tag eines Zugangs: das frühere aus letztem Zugangstag und 31. Juli (UT8). */
    public static function lastDay(TransitionRound $round): string
    {
        return TransitionTokens::endsAt($round)->subDay()->toDateString();
    }

    /** Organisation der Gemeinde in Ident, wie sie die Schulverwaltung gewählt hat (UT17); null = nicht gewählt. */
    private static function organizationOf(TransitionScopeMunicipality $municipality): ?string
    {
        return SendingMunicipality::query()->whereKey($municipality->sending_municipality_id)->first()?->ident_organization_id;
    }

    /**
     * Abgebende Gemeinde und Enddatum einer Übergabe. Mit ihrer Organisation endet der Zugang in Ident, sobald die Person dort austritt; ohne gilt
     * er höchstens 90 Tage (UT17).
     *
     * @return array{sending_organization: string, valid_until: string, anchor_organization_id?: string}
     */
    private static function terms(TransitionScopeMunicipality $municipality, ?string $organization, string $last): array
    {
        return ['sending_organization' => $municipality->reference] + ($organization !== null ? ['valid_until' => $last, 'anchor_organization_id' => $organization]
            : ['valid_until' => min($last, today()->addDays(self::DAYS_WITHOUT_ORGANIZATION)->toDateString())]);
    }

    /** Ende des Zugangs: nie später als übergeben, auch wenn Ident ein späteres nennt. */
    private static function endsOn(TransitionAssignmentProposal|TransitionLeadInvitation $proposal, string $validUntil, TransitionRound $round): string
    {
        $last = self::lastDay($round);

        return min($validUntil, $proposal->anchored ? $last : min($last, ($proposal->verified_at ?? now())->copy()->addDays(self::DAYS_WITHOUT_ORGANIZATION)->toDateString()));
    }

    /** @return array{function_role: string, scope: array{transition_class: string}} */
    private static function granted(string $scopeClassId): array
    {
        return ['function_role' => AccessFunctions::TEACHER, 'scope' => ['transition_class' => (string) TransitionScopeClass::query()->whereKey($scopeClassId)->value('reference')]];
    }

    /** @return array{function_role: string, scope: array{sending_organization: string}} */
    private static function grantedLead(TransitionScopeMunicipality $municipality): array
    {
        return ['function_role' => AccessFunctions::LEAD, 'scope' => ['sending_organization' => $municipality->reference]];
    }

    private static function sendingMunicipality(string $scopeClassId): ?TransitionScopeMunicipality
    {
        $class = TransitionScopeClass::query()->find($scopeClassId);

        return $class === null ? null : TransitionScopeMunicipality::query()->where('transition_scope_id', $class->transition_scope_id)
            ->where('sending_municipality_id', $class->sending_municipality_id)->first();
    }

    private static function scopeOf(TransitionAssignmentProposal|TransitionLeadInvitation|TransitionAssignmentBinding|TransitionLeadBinding $row, bool $lock = false): ?TransitionScope
    {
        $id = $row instanceof TransitionLeadBinding || $row instanceof TransitionLeadInvitation
            ? TransitionScopeMunicipality::query()->whereKey($row->transition_scope_municipality_id)->value('transition_scope_id')
            : TransitionScopeClass::query()->whereKey($row->transition_scope_class_id)->value('transition_scope_id');
        $query = TransitionScope::query()->whereKey($id);

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    private static function lockRound(string $classId): ?TransitionRound
    {
        return TransitionRound::query()->whereKey(TransitionClass::query()->whereKey($classId)->value('transition_round_id'))->lockForUpdate()->first();
    }

    private static function lockRoundOf(TransitionLeadInvitation $invitation): ?TransitionRound
    {
        return TransitionRound::query()->whereKey(self::scopeOf($invitation)?->transition_round_id)->lockForUpdate()->first();
    }

    private static function assertFree(TransitionAssignmentProposal $proposal): void
    {
        $blocked = TransitionProposals::blocked([$proposal->transition_class_id])[$proposal->transition_class_id.'|'.$proposal->transition_teacher_id] ?? null;
        if ($blocked !== null) {
            self::deny($blocked);
        }
    }

    /** Nur mit Rollen aus Ident in dieser Sitzung; Notfallkonten gibt es dort nie (UT14). */
    private static function assertViaIdent(User $user): void
    {
        if (! RoleModel::viaIdent($user)) {
            self::deny('Zugänge vergeben Sie nur, wenn Sie über EduKSX-Ident angemeldet sind.');
        }
    }

    private static function denyIdent(string $error): never
    {
        self::deny('Es ist nichts entstanden: '.IdentAccessClient::ERRORS[$error].'. Bitte später erneut versuchen.');
    }

    private static function deny(string $message, string $field = 'access'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
