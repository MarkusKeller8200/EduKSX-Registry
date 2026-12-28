<?php

namespace App\Transition\Access;

use App\Access\AccountAdministration;
use App\Access\PrimaryStaff;
use App\Jobs\SendTransitionCode;
use App\Mail\LeadCodeMail;
use App\Models\EmailDispatch;
use App\Models\SendingMunicipality;
use App\Models\TransitionClaim;
use App\Models\TransitionLeadBinding;
use App\Models\TransitionLeadInvitation;
use App\Models\TransitionRound;
use App\Models\TransitionScope;
use App\Models\TransitionScopeMunicipality;
use App\Models\User;
use App\Support\Organization;
use App\Testing\TestMode;
use App\Transition\Process\ParentDecisionMail;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Leitungen abgebender Schulgemeinden zu einem Zugang über EduKSX-Ident einladen (#510 Paket 6h, UT6, UT16): je Gemeinde und Übertritt höchstens
 * drei, offene Einladungen zählen mit. Zuerst liegt der Code bei EduKSX-Ident, dann geht die Mail hinaus. Rechte gibt erst die Bestätigung der
 * Rechteverwaltung ({@see TransitionHandovers}). Die Adresse steht nie im Protokoll.
 */
final class LeadInvitations
{
    public const DAYS = 14;

    /** Höchstzahl gültiger Leitungen je Gemeinde und Übertritt; Ident weist weitere ab (UT6). */
    public const MAX_LEADS = 3;

    private const GONE = 'Die Einladung besteht nicht mehr. Bitte die Seite neu laden.';

    /**
     * Offene Einladungen eines Übertritts.
     *
     * @return Collection<int, TransitionLeadInvitation>
     */
    public static function open(TransitionRound $round): Collection
    {
        return TransitionLeadInvitation::query()->where('expires_at', '>', now())->whereIn('transition_scope_municipality_id', self::municipalities($round)->select('id'))
            ->with(['municipality.municipality', 'claim'])->orderBy('created_at')->orderBy('id')->get();
    }

    /**
     * Gemeinden, deren Leitung sich einladen lässt, mit der Zahl der freien Plätze.
     *
     * @return list<array{id: string, name: string, free: int}>
     */
    public static function choices(TransitionRound $round): array
    {
        $rows = [];
        foreach (self::municipalities($round)->with('municipality')->get() as $row) {
            if ($row->municipality->archived_at === null) {
                $rows[] = ['id' => $row->sending_municipality_id, 'name' => $row->municipality->name, 'free' => max(0, self::MAX_LEADS - self::taken($row->id))];
            }
        }

        return array_values(collect($rows)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->all());
    }

    /** Einladen: Die Adresse kennt die Schule schon, sie gehört zur Domain der Gemeinde. Scheitert ein Schritt, bleibt nichts zurück. */
    public static function invite(User $user, TransitionRound $round, string $municipalityId, string $email): void
    {
        $email = Str::lower(trim($email));
        $scope = self::readyScope($round->id);
        // beendete Zugänge zuerst nachtragen, sonst zählten sie noch mit
        self::reconcile($scope);
        $invitation = DB::transaction(function () use ($user, $round, $scope, $municipalityId, $email): TransitionLeadInvitation {
            $locked = TransitionRound::query()->whereKey($round->id)->lockForUpdate()->first();
            $row = TransitionScopeMunicipality::query()->where('transition_scope_id', $scope->id)->where('sending_municipality_id', $municipalityId)->with('municipality')->lockForUpdate()->first();
            if ($locked === null || ! $locked->isAccessible() || $row === null) {
                self::deny('Diese Schulgemeinde gehört nicht zum Übertritt. Bitte die Seite neu laden.', 'municipality_id');
            }
            self::assertAddress($row->municipality, $email);
            foreach (TransitionLeadInvitation::query()->where('transition_scope_municipality_id', $row->id)->where('expires_at', '>', now())->get() as $open) {
                if ($open->email === $email) {
                    self::deny('Diese Adresse ist schon eingeladen. Bitte dort einen neuen Code senden.', 'email');
                }
            }
            if (TransitionLeadBinding::query()->where('transition_scope_municipality_id', $row->id)->whereHas('user', fn (Builder $q) => $q->whereRaw('lower(email) = ?', [$email]))->exists()) {
                self::deny('Diese Person hat schon einen Zugang als Leitung.', 'email');
            }
            if (self::taken($row->id) >= self::MAX_LEADS) {
                self::deny('Für diese Schulgemeinde gibt es schon drei Leitungen oder offene Einladungen. Bitte zuerst eine beenden oder zurückziehen.', 'municipality_id');
            }
            $invitation = new TransitionLeadInvitation;
            $invitation->forceFill(['transition_scope_municipality_id' => $row->id, 'state' => TransitionLeadInvitation::PURSUED, 'email' => $email, 'invited_by_id' => $user->id,
                'expires_at' => now()->addDays(self::DAYS)])->save();

            return $invitation;
        });
        try {
            self::deliver($scope, $invitation, 0);
        } catch (ValidationException $e) {
            // auch ohne hinterlegten Code nie sichtbar gewesen: ohne Eintrag im Protokoll wieder weg
            TransitionLeadInvitation::query()->whereKey($invitation->id)->where('codes_sent', 0)->delete();
            throw $e;
        }
    }

    /** Neuer Code: Der alte ist zuerst bei EduKSX-Ident gelöscht, Vergleich und Übergabe beginnen neu, die Frist bleibt (Auflage 1546). */
    public static function renew(TransitionLeadInvitation $invitation, int $seen): void
    {
        $roundId = TransitionScope::query()->whereKey(TransitionScopeMunicipality::query()->whereKey($invitation->transition_scope_municipality_id)->value('transition_scope_id'))->value('transition_round_id');
        $scope = self::readyScope((string) $roundId);
        self::check($invitation, $seen);
        TransitionProposals::dropCode($scope, $invitation);
        self::reconcile($scope);
        self::deliver($scope, $invitation, $seen);
    }

    /** Zurückziehen: Der Code wird bei Ident gelöscht, eine wartende Mail geht nicht mehr hinaus. */
    public static function withdraw(TransitionLeadInvitation $invitation): void
    {
        $scope = TransitionScope::query()->whereKey(TransitionScopeMunicipality::query()->whereKey($invitation->transition_scope_municipality_id)->value('transition_scope_id'))->first();
        $running = DB::transaction(function () use ($invitation): ?string {
            $locked = self::locked($invitation);
            $claim = TransitionClaim::query()->find($locked->transition_claim_id);
            TransitionAccesses::endInvitation($locked, TransitionAccesses::WITHDRAWN);
            if ($claim !== null) {
                TransitionCodes::release($claim);
            }

            return $locked->state === TransitionLeadInvitation::HANDED_OVER ? $claim?->claim_id : null;
        });
        if ($running !== null && $scope !== null) {
            // Übergabe offen: gleich löschen, damit sie dort niemand mehr bestätigt; gelingt es nicht, folgt der nächste Lauf
            IdentAccessClient::deleteClaim($scope, $running);
        }
    }

    private static function deliver(TransitionScope $scope, TransitionLeadInvitation $invitation, int $seen): void
    {
        self::check($invitation->fresh() ?? self::deny(self::GONE), $seen);
        $code = TransitionCodes::deposit($scope, $invitation->expires_at);
        if (is_string($code)) {
            TransitionProposals::denyIdent($code);
        }
        try {
            self::send($invitation, $code['claim'], $code['url'], $seen);
        } catch (ValidationException $e) {
            TransitionCodes::release($code['claim']);
            throw $e;
        }
    }

    private static function send(TransitionLeadInvitation $invitation, TransitionClaim $claim, string $url, int $seen): void
    {
        DB::transaction(function () use ($invitation, $claim, $url, $seen): void {
            $row = TransitionScopeMunicipality::query()->with('municipality')->find($invitation->transition_scope_municipality_id);
            $round = TransitionRound::query()->whereKey(TransitionScope::query()->whereKey($row?->transition_scope_id)->value('transition_round_id'))->lockForUpdate()->first();
            $locked = self::locked($invitation);
            self::check($locked, $seen);
            if ($row === null || $round === null || ! $round->isAccessible() || $locked->transition_claim_id !== null) {
                self::deny(self::GONE);
            }
            $first = $locked->codes_sent === 0;
            $locked->forceFill(['transition_claim_id' => $claim->id, 'codes_sent' => $locked->codes_sent + 1, 'mail_sent_at' => null])->save();
            $dispatch = EmailDispatch::query()->create([
                'transition_round_id' => $round->id,
                'message_type' => 'access_code',
                'recipient_email' => ParentDecisionMail::maskedAddress($locked->email),
                'status' => 'queued',
            ]);
            SendTransitionCode::dispatch($dispatch->id, $dispatch->organization_id, $locked->id, $claim->id, (new LeadCodeMail(
                $row->municipality->name,
                $round->name,
                $url,
                $locked->expires_at->format('d.m.Y, H:i').' Uhr',
            )))->afterCommit();
            SecurityLog::record($first ? 'transition_access.lead_invited' : 'transition_access.lead_code_renewed', Organization::id(),
                ['id' => $locked->id, 'municipality_id' => $row->sending_municipality_id, 'codes_sent' => $locked->codes_sent]);
        });
    }

    private static function check(TransitionLeadInvitation $invitation, int $seen): void
    {
        if ($invitation->codes_sent !== $seen) {
            self::deny('Die Einladung wurde gerade bearbeitet. Bitte die Seite neu laden.');
        }
        if ($invitation->expires_at->isPast()) {
            self::deny(self::GONE);
        }
        if ($invitation->codes_sent >= TransitionProposals::MAX_CODES) {
            self::deny('Für diese Einladung sind schon drei Codes versendet. Bitte zurückziehen und neu einladen.');
        }
    }

    /** Dieselben Regeln wie für jedes Konto einer Primarschulgemeinde; ein gesperrtes oder unbestätigtes klärt zuerst die Schule. */
    private static function assertAddress(SendingMunicipality $municipality, string $email): void
    {
        if ($municipality->archived_at !== null) {
            self::deny('Die Schulgemeinde ist archiviert.', 'municipality_id');
        }
        if (AccountAdministration::primaryDomain($municipality) === null) {
            self::deny('Bitte zuerst die Domain der Schulgemeinde unter «Schulen» eintragen (keine Freemail-Domain).', 'municipality_id');
        }
        if (! AccountAdministration::isAllowedPrimaryEmail($municipality, $email) || mb_strlen($email) > 254 || TestMode::inPersonaDomain($email)) {
            self::deny('Bitte eine Adresse in der Domain der Schulgemeinde verwenden, keine private.', 'email');
        }
        $existing = User::query()->whereRaw('lower(email) = ?', [$email])->first();
        if ($existing === null) {
            return;
        }
        if ($existing->sending_municipality_id !== $municipality->id) {
            self::deny('Diese Adresse gehört zu einem anderen Konto. Bitte eine andere verwenden.', 'email');
        }
        if (PrimaryStaff::isPending($existing) || $existing->isUnconfirmed()) {
            self::deny('Das Konto mit dieser Adresse ist noch nicht bestätigt. Bitte das zuerst unter «Schulen» klären.', 'email');
        }
        if (! $existing->isActive() && $existing->primary_access_paused_at === null && ! LeadAccounts::isReplaced($existing)) {
            self::deny('Das Konto mit dieser Adresse ist gesperrt. Bitte das zuerst mit der Administration klären.', 'email');
        }
    }

    /** Gültige Leitungen und offene Einladungen dieser Gemeinde */
    public static function taken(string $scopeMunicipalityId): int
    {
        return TransitionLeadBinding::query()->where('transition_scope_municipality_id', $scopeMunicipalityId)->where('ends_on', '>=', today()->toDateString())->count()
            + TransitionLeadInvitation::query()->where('transition_scope_municipality_id', $scopeMunicipalityId)->where('expires_at', '>', now())->count();
    }

    /** @return Builder<TransitionScopeMunicipality> */
    private static function municipalities(TransitionRound $round): Builder
    {
        return TransitionScopeMunicipality::query()->whereIn('transition_scope_id', TransitionScope::query()->where('transition_round_id', $round->id)->where('state', TransitionScope::OPEN)->select('id'));
    }

    private static function readyScope(string $roundId): TransitionScope
    {
        $scope = TransitionScope::query()->where('transition_round_id', $roundId)->where('state', TransitionScope::OPEN)->first();
        if ($scope === null || ! TransitionCodes::active() || ! TransitionCodes::ready($scope)) {
            self::deny('EduKSX-Ident hat den aktuellen Stand der Einschulung noch nicht bestätigt. Bitte später erneut versuchen.');
        }

        return $scope;
    }

    private static function reconcile(TransitionScope $scope): void
    {
        $compared = TransitionCodes::reconcileScope($scope);
        if (is_string($compared)) {
            TransitionProposals::denyIdent($compared);
        }
    }

    private static function locked(TransitionLeadInvitation $invitation): TransitionLeadInvitation
    {
        return TransitionLeadInvitation::query()->whereKey($invitation->id)->lockForUpdate()->first() ?? self::deny(self::GONE);
    }

    private static function deny(string $message, string $field = 'proposal'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
