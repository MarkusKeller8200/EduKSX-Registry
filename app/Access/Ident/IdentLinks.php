<?php

namespace App\Access\Ident;

use App\Access\AccountAdministration;
use App\Access\AccountLog;
use App\Mail\AccountNoticeMail;
use App\Models\User;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\IdentityLinks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Verknüpfungen der Konten mit EduKSX-Ident (#430): anzeigen und lösen. Angelegt werden sie nur im Ablauf des Core
 * (FederatedLogin), nach Passwort und zweitem Faktor.
 */
final class IdentLinks
{
    /** Seite im Personenmenü zeigen: wenn die Anbindung an ist oder noch eine Verknüpfung besteht. */
    public static function visible(User $user): bool
    {
        return (IdentLogin::enabled() && ! $user->isPrimaryOffice() && ! $user->is_test_persona) || IdentityLinks::isLinked($user->id);
    }

    /**
     * Verknüpfungen des Kontos für die Person selbst, mit allen gespeicherten Angaben (Auskunft, Auflage 1303).
     *
     * @return list<array{issuer: string, subject: string, linked_at: string}>
     */
    public static function of(User $user): array
    {
        return array_values(DB::table(Federation::TABLE)->where('account_id', $user->id)->orderBy('linked_at')->get(['issuer', 'subject', 'linked_at'])
            ->map(fn (object $row): array => [
                'issuer' => (string) $row->issuer,
                'subject' => (string) $row->subject,
                'linked_at' => Carbon::parse((string) $row->linked_at)->toDateString(),
            ])->all());
    }

    /**
     * Hat die letzte Änderung am Konto die Verknüpfung überholt (Auflagen 1301, 1302)? Neue E-Mail-Adresse, zweiter
     * Faktor zurückgesetzt oder Wechsel in die Primar-Verwaltung. Damit löst die Administration auch die Verknüpfung
     * eines verlorenen Kontos bei Ident; bei geschützten Konten nur der Befehl mit Auftragsreferenz.
     */
    public static function outdated(User $user): bool
    {
        return $user->wasChanged('email')
            || ($user->wasChanged('two_factor_confirmed_at') && $user->two_factor_confirmed_at === null)
            || ($user->wasChanged('role') && $user->isPrimaryOffice());
    }

    /**
     * Alle Verknüpfungen des Kontos lösen, festhalten und der Person melden; ohne Verknüpfung geschieht nichts. Die
     * Sitzungen enden sofort (KONZEPT-ANMELDUNG §4a, VK5): alle des Kontos, weil gespeichert nicht erkennbar ist, welche
     * über Ident begonnen haben.
     *
     * @param  Actor|null  $actor  null = Folge einer Änderung am Konto
     * @param  string|null  $via  Anlass fürs Protokoll; null = nach der handelnden Person
     * @param  string|null  $keepSession  laufende Sitzung der Person, wenn sie mit dem Passwort begonnen hat
     */
    public static function dissolve(User $user, ?Actor $actor = null, ?string $keepSession = null, ?string $via = null): bool
    {
        // alles oder nichts: Scheitert das Beenden der Sitzungen, bleibt die Verknüpfung (Auflage 1334)
        $dissolved = DB::transaction(function () use ($user, $actor, $keepSession, $via): bool {
            if (IdentityLinks::forgetAccount($user->id) === 0) {
                return false;
            }
            app(AccountAdministration::class)->endSessions($user, $keepSession);
            AccountLog::log('identity.unlinked', $user->organization_id, $actor ?? Actor::system(), [
                'provider' => IdentLogin::PROVIDER,
                'user_id' => $user->id,
                'via' => $via ?? ($actor === null ? 'account_changed' : 'self'),
            ]);

            return true;
        });
        if (! $dissolved) {
            return false;
        }
        // bei einer neuen E-Mail-Adresse an die bisherige, die noch zur verknüpften Person gehört
        Mail::to((string) $user->getOriginal('email'))->queue((new AccountNoticeMail('ident_unlinked', $user->name))->afterCommit());

        return true;
    }
}
