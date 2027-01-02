<?php

namespace App\Support;

use App\Access\AccountAdministration;
use App\Demo\DemoMode;
use App\Mail\MailGroup;
use EduKSX\Core\Mail\MailConnection;
use EduKSX\Core\Mail\MailConnections;
use EduKSX\Core\Settings\Settings;
use Illuminate\Contracts\Mail\Mailable as MailableContract;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Welcher Weg versendet die Mails von registry (#107, #108)? Der Baustein E-Mail-Versand von eduksx/core macht die
 * Standard-Verbindung seit 0.8 erst nach erfolgreicher Testmail zu `mail.default` (#117, `default_requires_test`).
 * registry verlangt zusätzlich, dass sie aktiv ist und – ausser in Entwicklung und Test – nicht «log» (Entscheid nach
 * Review PR #129): Bis dahin bleibt
 * der Mailer aus der Umgebung (MAIL_*, «Server-Einstellung») mit dem Absender aus den Einstellungen massgebend. Eine
 * falsch eingegebene Verbindung versendet so nichts. Der feste Satz der Komponente `MailConnections` («Bis dahin werden
 * keine E-Mails verschickt») gilt nur für die Verbindungen; die Seite ordnet ihn im eigenen Hinweis ein (Folge-Issue
 * EduKSX-UI: Text per Prop). Eine Verbindung mit Anbieter `log` gilt ausserhalb von Entwicklung und Test nie als
 * aktiv (Auflage 290).
 *
 * Eingriff: nach jedem Übernehmen der Verbindungen durch Core – beim Auflösen von `mail.manager` (AppServiceProvider)
 * und nach jeder Anfrage an die Endpunkte des E-Mail-Versands (MailConnectionAudit, `refresh()`), weil Core dort mit
 * `apply(force: true)` neu übernimmt – setzt `enforce()` `mail.default` und `mail.from` auf die Werte der Umgebung
 * zurück, solange keine geprüfte Standard-Verbindung besteht. Weitere Mailer `eduksx-<id>` (z. B. für die Testmail)
 * bleiben unberührt.
 */
final class MailRouting
{
    /** Container: Mailer und Absender aus der Umgebung, festgehalten vor dem ersten Übernehmen der Verbindungen. */
    public const SERVER = 'registry.mail.server';

    /** Beschriftung im Mail-Protokoll: Mailer aus MAIL_*. */
    public const SERVER_LABEL = 'Server-Einstellung';

    /** Beschriftung im Mail-Protokoll: Mailer einer inzwischen gelöschten Verbindung. */
    public const DELETED_LABEL = 'gelöschte Verbindung';

    /** So lange warten Mails höchstens auf eine neue Anmeldung des Versandkontos (#1071); danach gelten sie als fehlgeschlagen. */
    public const WAIT_DAYS = 3;

    /** Vermerk in `settings`: Verbindung und Beginn des Ausfalls. Keine Einstellung der Oberfläche. */
    private const OUTAGE = 'mail.sign_in_outage';

    /** Beim Start (register): Werte aus der Umgebung festhalten; Core übernimmt die Verbindungen erst später. */
    public static function rememberServer(): void
    {
        app()->instance(self::SERVER, [
            'mail.default' => config('mail.default'),
            'mail.from.address' => config('mail.from.address'),
            'mail.from.name' => config('mail.from.name'),
        ]);
    }

    /**
     * Standard-Verbindung, über die registry tatsächlich versendet: Versand nicht über die Umgebung gesperrt,
     * Standard-Verbindung aktiv und geprüft. Sonst null (dann gilt die Server-Einstellung).
     */
    public static function activeConnection(): ?MailConnection
    {
        if (MailConnections::locked()) {
            return null;
        }
        $connection = RegistrySettings::defaultConnection();

        return $connection !== null && self::usable($connection) ? $connection : null;
    }

    /**
     * Kann registry über diese Verbindung versenden? Aktiv und mit einer Testmail geprüft; «log» schreibt die ganze Mail
     * ins Server-Log und gilt ausserhalb von Entwicklung und Test nie (Auflage 290).
     */
    public static function usable(MailConnection $connection): bool
    {
        if (! $connection->is_active || ! $connection->verified()) {
            return false;
        }

        return $connection->provider !== 'log' || MailConnections::logProviderAllowed();
    }

    /**
     * Mailer für eine Mailart (#131): die zugeordnete Verbindung, wenn die Gruppe zuordenbar ist (Auflagen 550, 551) und
     * die Verbindung verwendbar ist und ihr Absender in den erlaubten Domains liegt (Auflage 555); sonst die geprüfte
     * Standard-Verbindung, sonst die Server-Einstellung. Bei Sperre über die Umgebung und im Demo-Modus immer die
     * Server-Einstellung (Auflage 556). Ist der Mailer einer Verbindung in diesem Prozess noch nicht übernommen (z. B.
     * ein Worker, der vor dem Anlegen gestartet ist), übernimmt Core die Verbindungen neu; sonst Server-Einstellung.
     */
    public static function mailerFor(MailGroup $group): string
    {
        if (MailConnections::locked() || DemoMode::enabled()) {
            return self::serverMailer();
        }
        MailConnections::apply();
        $mailer = self::assigned($group)?->mailer() ?? self::activeConnection()?->mailer();
        if ($mailer === null) {
            return self::serverMailer();
        }
        if (config('mail.mailers.'.$mailer) === null) {
            MailConnections::apply(force: true);
            self::enforce();
        }

        return config('mail.mailers.'.$mailer) !== null ? $mailer : self::serverMailer();
    }

    /**
     * Zustand einer Mailart, deren Versandkonto sich erneut bei Microsoft anmelden muss (#1071): `waiting` bis {@see WAIT_DAYS} Tage
     * nach dem Ausfall, danach `over`, null ohne Ausfall. Gilt, bis die Verbindung wieder angemeldet und geprüft ist. So geht auch
     * beim Beheben (ändern, trennen, neu anmelden) nichts über die Server-Einstellung.
     */
    public static function signInState(MailGroup $group): ?string
    {
        if (MailConnections::locked() || DemoMode::enabled() || ($outage = self::outage()) === null) {
            return null;
        }
        $id = $outage['connection']->id;
        $assigned = self::assigned($group);
        $affected = $assigned !== null ? $assigned->id === $id : self::chosen($group) === $id || $outage['connection']->is_default;

        return ! $affected ? null : ($outage['over'] ? 'over' : 'waiting');
    }

    /**
     * Ausfall der Anmeldung einer verwendeten Verbindung, null ohne Ausfall. `over`: Die Wartezeit ist vorbei.
     *
     * @return array{connection: MailConnection, over: bool}|null
     */
    public static function outage(): ?array
    {
        $value = DB::table('settings')->where('key', self::OUTAGE)->value('value');
        $outage = is_string($value) ? json_decode($value, true) : null;
        $connection = is_array($outage) ? MailConnection::query()->find($outage['connection'] ?? '') : null;
        if (! $connection instanceof MailConnection || ! $connection->is_active || ! $connection->usesAccount() || self::healthy($connection)
            || ! ($connection->is_default || in_array($connection->id, array_map(self::chosen(...), MailGroup::assignable()), true))) {
            return null;
        }

        return ['connection' => $connection, 'over' => ! Carbon::parse((string) $outage['since'])->isAfter(now()->subDays(self::WAIT_DAYS))];
    }

    /** Microsoft nimmt die Anmeldung nicht mehr an (Ereignis des Core, einmal je Ausfall). */
    public static function signInExpired(string $connectionId): void
    {
        DB::table('settings')->updateOrInsert(['key' => self::OUTAGE], [
            'value' => json_encode(['connection' => $connectionId, 'since' => now()->toIso8601String()]), 'updated_at' => now(),
        ]);
    }

    private static function healthy(MailConnection $connection): bool
    {
        return $connection->verified() && ! $connection->signInRequired();
    }

    /** ID der zugeordneten Verbindung, auch wenn sie gerade nicht verwendbar ist. */
    private static function chosen(MailGroup $group): ?string
    {
        $key = $group->routable() ? $group->settingKey() : null;
        $id = $key !== null ? trim(app(Settings::class)->string($key)) : '';

        return $id !== '' ? $id : null;
    }

    /** Zugeordnete, verwendbare Verbindung einer Mailart; null = keine (dann Standard). */
    public static function assigned(MailGroup $group): ?MailConnection
    {
        $key = $group->settingKey();
        if ($key === null || ! $group->routable()) {
            return null;
        }
        try {
            $id = trim(app(Settings::class)->string($key));
            if ($id === '' || RegistrySettings::defaultConnection() === null) {
                return null;
            }
            $connection = MailConnection::query()->whereKey($id)->first();
        } catch (Throwable) {
            return null;
        }
        if (! $connection instanceof MailConnection || ! self::usable($connection) || ! AccountAdministration::isAllowedEmail($connection->from_address)) {
            return null;
        }

        return $connection;
    }

    /** Mailer aus der Umgebung (MAIL_*), festgehalten beim Start. */
    public static function serverMailer(): string
    {
        $server = app()->bound(self::SERVER) ? app(self::SERVER) : [];
        $mailer = is_array($server) ? (string) ($server['mail.default'] ?? '') : '';

        return $mailer !== '' ? $mailer : (string) config('mail.default');
    }

    /** Ohne geprüfte Standard-Verbindung: `mail.default` und Absender wieder aus der Umgebung. */
    public static function enforce(): void
    {
        if (MailConnections::locked() || ! app()->bound(self::SERVER)) {
            return;
        }
        if (! str_starts_with((string) config('mail.default'), MailConnections::MAILER_PREFIX)) {
            return;
        }
        if (self::activeConnection() !== null) {
            return;
        }
        /** @var array<string, mixed> $server */
        $server = app(self::SERVER);
        Config::set($server);
    }

    /**
     * Nach einer Anfrage an die Endpunkte des E-Mail-Versands: Verbindungen neu übernehmen und danach `enforce()`. Neu
     * übernehmen ist nötig, weil `enforce()` beim ersten Auflösen von `mail.manager` mitten in der Anfrage (z. B. vor
     * der Testmail) zurückgesetzt haben kann, bevor die Verbindung geprüft war.
     */
    public static function refresh(): void
    {
        MailConnections::apply(force: true);
        self::enforce();
        // wieder angemeldet und geprüft: Der Ausfall ist vorbei, spätere Änderungen folgen der üblichen Regel (#1071)
        $outage = self::outage();
        if ($outage === null) {
            DB::table('settings')->where('key', self::OUTAGE)->delete();
        }
    }

    /**
     * Mailer, über den eine Mail eben versandt wurde (Versandprotokoll `email_dispatches.mailer`): bei einer Mail mit
     * Mailart der tatsächlich gewählte (`RoutedMail`), sonst der Standard-Mailer. Nur die Kennung (`eduksx-<id>`,
     * `smtp` …), nie Host, Benutzer oder Absender (Auflage 554).
     */
    public static function currentMailer(?MailableContract $mailable = null): string
    {
        $mailer = $mailable instanceof Mailable && (string) $mailable->mailer !== '' ? (string) $mailable->mailer : (string) config('mail.default');

        return Str::limit($mailer, 64, '');
    }

    /**
     * Versandweg im Mail-Protokoll (Einstellungen › System): «Server-Einstellung» für Mailer aus MAIL_*, die
     * Bezeichnung der Verbindung für `eduksx-<id>`, «gelöschte Verbindung», wenn es sie nicht mehr gibt; «–» vor dem
     * Versand. Nie Host oder Zugangsdaten.
     */
    public static function label(?string $mailer): string
    {
        if ($mailer === null || $mailer === '') {
            return '–';
        }
        if (! str_starts_with($mailer, MailConnections::MAILER_PREFIX)) {
            return self::SERVER_LABEL;
        }
        try {
            $name = MailConnection::query()->whereKey(substr($mailer, strlen(MailConnections::MAILER_PREFIX)))->value('name');
        } catch (Throwable) {
            $name = null;
        }

        return is_string($name) && $name !== '' ? $name : self::DELETED_LABEL;
    }
}
