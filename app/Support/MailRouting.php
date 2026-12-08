<?php

namespace App\Support;

use App\Http\Middleware\MailConnectionAudit;
use EduKSX\Core\Mail\MailConnection;
use EduKSX\Core\Mail\MailConnections;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use Throwable;

/**
 * Welcher Weg versendet die Mails von registry (#107, #108)? Der Baustein E-Mail-Versand von eduksx/core macht die
 * Standard-Verbindung zu `mail.default` (mit ihrem Absender), sobald sie besteht – auch ungeprüft. registry verwendet
 * sie erst, wenn sie mit einer Testmail geprüft ist (`verified_at`, Entscheid nach Review PR #129): Bis dahin bleibt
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

        if ($connection === null || ! $connection->is_active || ! $connection->verified()) {
            return null;
        }
        // Auflage 290: «log» schreibt die ganze Mail ins Server-Log – ausserhalb von Entwicklung und Test nie verwenden
        if ($connection->provider === 'log' && ! app()->environment(MailConnectionAudit::LOG_ENVIRONMENTS)) {
            return null;
        }

        return $connection;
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
    }

    /** Mailer, über den eine Mail eben versandt wurde (Versandprotokoll `email_dispatches.mailer`). */
    public static function currentMailer(): string
    {
        return Str::limit((string) config('mail.default'), 64, '');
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
