<?php

namespace App\Access;

use App\Mail\RoleRequestMail;
use App\Models\User;
use EduKSX\Core\Data\Actor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Zusatzrolle «Auskunft» (#23, #261; Entscheid U60, Auflagen 925–929, 949): gemeinsame Regeln für den Vier-Augen-Antrag
 * (RoleRequests), das Entziehen in der Benutzerverwaltung und den Befehl registry:auskunft-rolle (Notweg).
 * - Nur aktive Konten der Verwaltung Sek einschliesslich Administration (SUBJECT_ACCESS_BASE_ROLES; Auflage 925
 *   aufgehoben durch Entscheid 13.12.2026), keine Testpersonen, nicht «Alle Rollen», nicht die Primar-Verwaltung (927).
 * - Vergabe und Entzug auf jedem Weg ins Sicherheitsprotokoll (nur IDs, Rolle, Weg; Grund = Geschäftsnummer) und als
 *   Mail an die Zielperson und die Funktionsadresse der Schulleitung (928).
 */
final class SubjectAccessRole
{
    /** Grund, weshalb das Konto die Zusatzrolle nicht erhalten kann, sonst null. */
    public static function denialReason(User $target): ?string
    {
        return match (true) {
            RoleModel::active() => RoleModel::moved(),
            $target->is_test_persona || $target->role === User::TEST_ALL => 'Testpersonen erhalten die Zusatzrolle «Auskunft» nicht.',
            $target->isPrimaryOffice() => 'Konten der Schulverwaltung einer Primarschulgemeinde erhalten die Zusatzrolle «Auskunft» nicht.',
            ! in_array($target->role, User::SUBJECT_ACCESS_BASE_ROLES, true) => 'Die Zusatzrolle «Auskunft» gibt es nur zusammen mit einer Rolle der Verwaltung Sek.',
            ! $target->isActive() => 'Das Konto ist gesperrt.',
            $target->isUnconfirmed() => RoleRequests::UNCONFIRMED,
            $target->subject_access_at !== null && ! RoleModel::dormant($target, User::SUBJECT_ACCESS) => 'Das Konto hat die Zusatzrolle «Auskunft» schon.',
            default => null,
        };
    }

    /** Zuweisen (Antrag bestätigt bzw. Befehl): setzt nur subject_access_at, Protokoll und Mitteilung. */
    public static function grant(User $target, string $via, string $reference, ?Actor $actor = null, ?string $roleRequestId = null): void
    {
        $target->forceFill(['subject_access_at' => now()])->save();
        AccountLog::record('subject_access.role_granted', $target->organization_id, array_filter([
            'user_id' => $target->id, 'role' => $target->role, 'via' => $via, 'role_request_id' => $roleRequestId,
        ], fn (?string $value): bool => $value !== null), $reference !== '' ? $reference : null, $actor);
    }

    /**
     * Entziehen (Benutzerverwaltung bzw. Befehl): Rechte nehmen nur ab, daher ohne zweite Person. Lädt das Konto in der
     * Transaktion gesperrt neu; hat es die Zusatzrolle (inzwischen) nicht, geschieht nichts (kein Protokoll, keine
     * Mitteilung) und das Ergebnis ist false. Die Mitteilung geht erst nach dem Commit.
     */
    public static function revoke(User $target, string $via, string $reference, ?Actor $actor = null): bool
    {
        $revoked = DB::transaction(function () use ($target, $via, $reference, $actor): bool {
            $locked = User::query()->lockForUpdate()->find($target->id);
            if (! $locked instanceof User || $locked->subject_access_at === null) {
                return false;
            }
            $locked->forceFill(['subject_access_at' => null])->save();
            AccountLog::record('subject_access.role_revoked', $locked->organization_id, [
                'user_id' => $locked->id, 'via' => $via,
            ], $reference !== '' ? $reference : null, $actor);

            return true;
        });
        $target->refresh();
        if ($revoked) {
            self::notify('withdrawn', $target, $reference);
        }

        return $revoked;
    }

    /** Mitteilung an die Zielperson und die Funktionsadresse der Schulleitung (Auflage 928). */
    public static function notify(string $kind, User $target, string $reference): void
    {
        $label = User::ROLE_LABELS[User::SUBJECT_ACCESS];
        $recipients = array_values(array_unique(array_filter([$target->noticeEmail(), RoleRequests::schoolHeadAddress()])));
        foreach ($recipients as $address) {
            Mail::to($address)->queue(new RoleRequestMail($kind, $target->name, $label, $reference));
        }
    }
}
