<?php

namespace App\Access\Ident;

use App\Access\AccountAdministration;
use App\Access\AccountLog;
use App\Mail\AccountNoticeMail;
use App\Models\User;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use LogicException;

/**
 * Konto ohne Passwort auf Passwort und eigenen zweiten Faktor umstellen (#432, Plan C2 N7, VK14 a): im Auftrag der Schule, die
 * die Identität der Person geprüft hat. Löst die Verknüpfung; die beauftragende Person gibt eine neue nicht selbst frei.
 */
final class IdentConversion
{
    /** Hat das Konto schon umgestellt, die Einladung aber noch nicht zu Ende gebracht? Dann lässt sie sich neu senden. */
    public static function pending(User $user): bool
    {
        if ($user->isIdentOnly() || $user->hasTwoFactor() || $user->isPrimaryOffice() || $user->is_test_persona || IdentityLinks::isLinked($user->id)) {
            return false;
        }
        // nur wer umgestellt wurde und seither keinen eigenen zweiten Faktor eingerichtet hat, nie ein gewöhnliches Konto
        $last = DB::table(SecurityLog::table())->where('erasable_value', strtolower($user->id))
            ->whereIn('action', ['account.ident_converted', 'mfa.enabled'])->orderByDesc('id')->value('action');

        return $last === 'account.ident_converted';
    }

    /** Weshalb sich das Konto nicht umstellen lässt; null = möglich */
    public static function problem(User $user, ?string $newEmail): ?string
    {
        return match (true) {
            ! $user->isIdentOnly() && ! self::pending($user) => 'Dieses Konto hat ein eigenes Passwort. Zurücksetzen geht mit registry:konto-anlegen --zuruecksetzen.',
            $user->ident_held === IdentHeld::DELETE => 'EduKSX-Ident hat dieses Konto als gelöscht gemeldet. Zuerst entscheidet die Schule in der Administration, ob es bleibt.',
            ! $user->isActive() => 'Das Konto ist gesperrt. Dieser Befehl entsperrt nie.',
            IdentAbsence::pauses($user) => 'Der Zugang ruht nach dem Bestandsabgleich mit EduKSX-Ident. Zuerst klären, ob das Konto dort noch besteht.',
            $newEmail !== null && ! $user->isIdentOnly() => 'Das Konto ist schon umgestellt. Die Einladung geht nur an die aktuelle Adresse.',
            $newEmail !== null && ! IdentNewAccounts::usable($newEmail) => 'Die neue Adresse geht nicht: Sie muss gültig sein, in einer erlaubten Domain der Schule liegen und darf zu keinem Konto gehören.',
            default => null,
        };
    }

    public static function run(User $target, User $person, ?string $newEmail, string $reason): void
    {
        DB::transaction(function () use ($target, $person, $newEmail, $reason): void {
            $user = User::query()->lockForUpdate()->findOrFail($target->id);
            if ($person->is($user) || ($problem = self::problem($user, $newEmail)) !== null) {
                throw new LogicException($problem ?? 'Den Auftrag erteilt eine andere Person.');
            }
            $actor = new Actor('user', $person->id);
            $previous = $user->email;
            $resend = ! $user->isIdentOnly();
            // zuerst lösen: Die Mitteilung geht an die bisherige Adresse, und die Person steht an der Sperre
            IdentLinks::dissolve($user, $actor, via: 'converted');
            $user->forceFill(['ident_only_at' => null, 'password' => AccountAdministration::unusablePassword(), 'email' => $newEmail ?? $previous])->save();
            app(AccountAdministration::class)->endSessions($user);
            if (! $resend) {
                AccountLog::log('account.ident_converted', $user->organization_id, $actor, ['user_id' => $user->id], $reason);
            }
            if ($newEmail !== null) {
                AccountLog::log('account.email_changed', $user->organization_id, $actor, ['user_id' => $user->id], $reason);
                Mail::to($previous)->queue((new AccountNoticeMail('email_changed', $user->name))->afterCommit());
            }
            // mit Person: Es ist ein Link zum Setzen offen (PasswordLinks)
            AccountLog::log('password.reset', $user->organization_id, $actor, ['user_id' => $user->id, 'via' => 'invitation'], $reason);
            Mail::to($user->email)->queue(AccountAdministration::invitationMail($user)->afterCommit());
        });
    }
}
