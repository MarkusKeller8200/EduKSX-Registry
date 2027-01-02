<?php

namespace App\Transition\Parents\Access;

use App\Models\ParentAccess;
use App\Support\Organization;
use App\Transition\Access\GuestAccesses;
use EduKSX\Core\Access\GuestAccess;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Elternzugang aus Sicht der Verwaltung (#916): Einzelheiten, Verlauf und was sie neu auslösen darf (Bestätigung, Link, Brief mit
 * Code). Der Verlauf ist die einzige Ausnahme zur gesperrten Einsicht ins Sicherheitsprotokoll (Auflagen 1288, 2311): feste Liste
 * von Vorgängen, nur dieser Zugang, nur Tag und belegte Art der handelnden Stelle.
 */
final class OfficeAccess
{
    public const CONFIRM = 'confirm';

    public const LINK = 'link';

    public const LETTER = 'letter';

    public const HISTORY_LIMIT = 50;

    /**
     * Vorgänge im Verlauf. Nie einzelne Anmeldungen oder Fehlversuche (Auflage 2311).
     */
    private const EVENTS = [
        'parent_access.confirmation_requested' => 'Bestätigung der E-Mail-Adresse angefordert',
        'parent_access.email_confirmed' => 'E-Mail-Adresse bestätigt',
        'parent_access.link_sent' => 'Link gesendet',
        'parent_access.invited' => 'Einladung zum Gespräch mit Link gesendet',
        'parent_access.class_announced' => 'Klassenzuteilung mit Link gesendet',
        'parent_access.code_issued' => 'Brief mit Code gedruckt',
        'parent_access.code_replaced' => 'Brief mit neuem Code gedruckt, der frühere gilt nicht mehr',
        'parent_access.login_without_letter' => 'Anmeldung ohne Brief eingerichtet',
        'parent_access.login_with_letter' => 'Auf Brief umgestellt',
        'parent_access.locked' => 'Nach zu vielen Fehlversuchen gesperrt',
        'parent_access.unlocked' => 'Entsperrt',
        'parent_access.revoked' => 'Widerrufen',
        'parent_access.restored' => 'Widerruf aufgehoben',
        'parent_access.no_access_set' => '«Kein Elternzugang» vermerkt',
        'parent_access.no_access_removed' => 'Vermerk «kein Elternzugang» entfernt',
    ];

    /**
     * Warum die Verwaltung etwas nicht auslösen kann, je Aktion; null = möglich. Gilt für Anzeige und Ausführung.
     *
     * @return array{confirm: string|null, link: string|null, letter: string|null}
     */
    public static function blocked(ParentAccess $access): array
    {
        $guardian = $access->guardian;
        $always = match (true) {
            $access->student->round->isHeld() => 'Zuerst den Stand nach dem Zurückspielen der Sicherung bestätigen.',
            ! ParentAccessService::studentOpen($access->student) => 'Für dieses Kind ist kein Elternzugang mehr möglich.',
            $guardian->blocked() => $guardian->blockedReason(),
            $access->no_access_at !== null => 'Für diese Person ist «kein Elternzugang» vermerkt.',
            $access->revoked_at !== null => ParentAccessService::REVOKED,
            $access->locked_at !== null => 'Der Zugang ist gesperrt. Bitte zuerst entsperren.',
            ! ParentAccessService::validEmail($guardian->email) => 'Für diese Person ist keine gültige E-Mail-Adresse erfasst.',
            default => null,
        };
        $confirmed = ParentAccessService::confirmed($access, $guardian);
        $unconfirmed = $confirmed ? null : 'Die E-Mail-Adresse ist noch nicht bestätigt.';

        return [
            self::CONFIRM => $always ?? ($confirmed ? 'Die E-Mail-Adresse ist bereits bestätigt.' : null),
            self::LINK => $always ?? $unconfirmed ?? (LoginWithoutLetter::blocked($access, $guardian) ? LoginWithoutLetter::BLOCKED : null),
            self::LETTER => $always ?? $unconfirmed ?? (LoginWithoutLetter::applies($access) ? 'Diese Person meldet sich ohne Brief an.' : null),
        ];
    }

    /** @throws ValidationException */
    public static function assertPossible(ParentAccess $access, string $action): void
    {
        $reason = self::blocked($access)[$action] ?? null;
        if ($reason !== null) {
            throw ValidationException::withMessages(['parent_access' => $reason]);
        }
    }

    /**
     * Einzelheiten: nur Tage und Zahlen, nie Adresse, auch nicht gekürzt (Auflagen 1740, 2310).
     *
     * @return array{confirmed_on: string|null, confirmation_requested_on: string|null, link_sent_on: string|null, link_valid_until: string|null, code_issued_on: string|null, code_valid_until: string|null, code_issued_by_office: bool, without_letter: bool, last_used_on: string|null, failed_attempts: int, lock_after: int, locked_on: string|null, revoked_on: string|null, blocked: array{confirm: string|null, link: string|null, letter: string|null}}
     */
    public static function details(ParentAccess $access): array
    {
        $confirmed = ParentAccessService::confirmed($access, $access->guardian);
        $status = ParentAccessService::status($access, $access->guardian);

        return [
            'confirmed_on' => $confirmed ? self::day($access->email_confirmed_at) : null,
            'confirmation_requested_on' => $status['confirmation_pending'] ? self::day($access->confirm_sent_at) : null,
            'link_sent_on' => $status['link_active'] ? self::day($access->link_sent_at) : null,
            'link_valid_until' => $status['link_valid_until'],
            'code_issued_on' => $status['code_issued_on'],
            'code_valid_until' => $status['has_code'] ? self::day($access->code_expires_at) : null,
            'code_issued_by_office' => $status['code_by_office'],
            'without_letter' => $status['without_letter'],
            'last_used_on' => $status['last_used_on'],
            'failed_attempts' => $access->failed_attempts,
            'lock_after' => GuestAccess::setting(GuestAccesses::PARENT, 'lock_after', 10),
            'locked_on' => self::day($access->locked_at),
            'revoked_on' => self::day($access->revoked_at),
            'blocked' => self::blocked($access),
        ];
    }

    /**
     * Verlauf dieses einen Zugangs, neueste zuerst. Gesucht nach der ID des Zugangs, nie nach dem Kind: Die andere Person darf nicht erscheinen.
     *
     * @return array{entries: list<array{on: string, event: string, by: string}>, more: bool}
     */
    public static function history(ParentAccess $access): array
    {
        $rows = DB::table(SecurityLog::table())
            ->where('organization_id', Organization::id())
            ->whereIn('action', array_keys(self::EVENTS))
            ->when($access->created_at !== null, fn ($q) => $q->where('occurred_at', '>=', $access->created_at?->copy()->utc()->subMinute()->toDateTimeString()))
            ->whereNull('erased_at')
            ->where('details->parent_access_id', $access->id)
            ->orderByDesc('id')->limit(self::HISTORY_LIMIT + 1)->get(['occurred_at', 'action', 'actor_type']);

        return [
            'entries' => array_values($rows->take(self::HISTORY_LIMIT)->map(fn (object $row): array => [
                'on' => Carbon::parse((string) $row->occurred_at, 'UTC')->setTimezone('Europe/Zurich')->toDateString(),
                'event' => self::EVENTS[(string) $row->action],
                'by' => self::by((string) $row->action, (string) $row->actor_type),
            ])->all()),
            'more' => $rows->count() > self::HISTORY_LIMIT,
        ];
    }

    /** Nur was belegt ist: Ein Konto kann der Verwaltung oder einer Klassenlehrperson gehören. */
    private static function by(string $action, string $actorType): string
    {
        return match (true) {
            // ausgelöst haben kann die Sperre jede Person mit dem Link
            $action === 'parent_access.locked' => 'automatisch',
            in_array($actorType, ['user', 'access_link'], true) => 'Schule',
            $actorType === 'parent_access' => 'Elternzugang',
            default => 'System',
        };
    }

    private static function day(?Carbon $at): ?string
    {
        return $at?->copy()->setTimezone('Europe/Zurich')->toDateString();
    }
}
