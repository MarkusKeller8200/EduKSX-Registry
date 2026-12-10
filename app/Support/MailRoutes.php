<?php

namespace App\Support;

use App\Mail\MailGroup;
use EduKSX\Core\Mail\MailConnections;
use EduKSX\Core\Security\SecurityLog;
use EduKSX\Core\Settings\Settings;
use Throwable;

/**
 * Versand nach Mailart (#131): Zuordnung Mailart → Verbindung in den Einstellungen `mail.route.<gruppe>` (Historie in
 * `data_changes`). Änderungen stehen im Sicherheitsprotokoll als `settings.updated` mit `mail_route_changed` und
 * `routes` (Gruppe → ID der Verbindung oder leer), nie mit Adressen (Auflage 553).
 */
final class MailRoutes
{
    /**
     * Angaben für die Seite: je Gruppe Bezeichnung, Hinweis, gespeicherte Verbindung, ob zuordenbar und der Weg, über
     * den die Mails heute tatsächlich gehen.
     *
     * @return list<array{group: string, label: string, hint: string, value: string, routable: bool, locked_reason: string|null, effective: string, fallback: bool}>
     */
    public static function overview(): array
    {
        $settings = app(Settings::class);
        $default = MailRouting::activeConnection();
        $defaultLabel = $default !== null ? 'Standard-Verbindung «'.$default->name.'»' : MailRouting::SERVER_LABEL;
        $rows = [];
        foreach (MailGroup::cases() as $group) {
            $key = $group->settingKey();
            $value = $key !== null ? trim(self::read($settings, $key)) : '';
            $assigned = MailConnections::locked() ? null : MailRouting::assigned($group);
            $rows[] = [
                'group' => $group->value,
                'label' => $group->label(),
                'hint' => $group->hint(),
                'value' => $value,
                'routable' => $group->routable() && ! MailConnections::locked(),
                'locked_reason' => MailConnections::locked() ? 'Versand nur über die Server-Einstellung.' : $group->lockedReason(),
                'effective' => $assigned !== null ? 'Verbindung «'.$assigned->name.'»' : $defaultLabel,
                // gespeichert, aber nicht verwendbar (inaktiv, ungeprüft, gelöscht, gesperrt)
                'fallback' => $value !== '' && $assigned === null,
            ];
        }

        return $rows;
    }

    /**
     * Wählbare Verbindungen: aktiv und geprüft (wie `MailRouting::usable`).
     *
     * @return list<array{id: string, name: string}>
     */
    public static function options(): array
    {
        if (MailConnections::locked()) {
            return [];
        }
        try {
            $connections = MailConnections::all();
        } catch (Throwable) {
            return [];
        }
        $options = [];
        foreach ($connections as $connection) {
            if (MailRouting::usable($connection)) {
                $options[] = ['id' => $connection->id, 'name' => $connection->name];
            }
        }

        return $options;
    }

    /**
     * Zuordnungen speichern. Erlaubt sind leer (Standard) oder die ID einer wählbaren Verbindung; nicht zuordenbare
     * Gruppen bleiben unverändert (Auflagen 550, 551).
     *
     * @param  array<string, mixed>  $input  Gruppe → ID oder leer
     * @return array{changed: list<string>, errors: array<string, string>}
     */
    public static function save(array $input, string $actor): array
    {
        $allowed = array_column(self::options(), 'id');
        $values = [];
        $errors = [];
        foreach (MailGroup::assignable() as $group) {
            if (! array_key_exists($group->value, $input)) {
                continue;
            }
            $value = is_string($input[$group->value]) ? trim($input[$group->value]) : '';
            if (app(Settings::class)->locked((string) $group->settingKey()) !== null) {
                continue;
            }
            if (! $group->routable() || MailConnections::locked()) {
                if ($value !== '') {
                    $errors[$group->value] = '«'.$group->label().'»: '.($group->lockedReason() ?? 'nicht zuordenbar.');
                }

                continue;
            }
            if ($value !== '' && ! in_array($value, $allowed, true)) {
                $errors[$group->value] = '«'.$group->label().'»: nur aktive, geprüfte Verbindungen.';

                continue;
            }
            $values[(string) $group->settingKey()] = $value;
        }
        if ($errors !== []) {
            return ['changed' => [], 'errors' => $errors];
        }
        $changed = app(Settings::class)->set($values, $actor);
        if ($changed !== []) {
            self::log($changed);
        }

        return ['changed' => $changed, 'errors' => []];
    }

    /** Nach dem Löschen einer Verbindung: Zuordnungen auf diese Verbindung leeren und protokollieren (Auflage 553). */
    public static function forget(string $connectionId, string $actor): void
    {
        $settings = app(Settings::class);
        $values = [];
        foreach (MailGroup::assignable() as $group) {
            $key = (string) $group->settingKey();
            if (trim(self::read($settings, $key)) === $connectionId && $settings->locked($key) === null) {
                $values[$key] = '';
            }
        }
        if ($values === []) {
            return;
        }
        $changed = $settings->set($values, $actor);
        if ($changed !== []) {
            self::log($changed, 'connection_deleted');
        }
    }

    /** @param  list<string>  $changed */
    private static function log(array $changed, ?string $reason = null): void
    {
        $settings = app(Settings::class);
        $routes = [];
        foreach (MailGroup::assignable() as $group) {
            $key = (string) $group->settingKey();
            if (in_array($key, $changed, true)) {
                $routes[$group->value] = trim(self::read($settings, $key));
            }
        }
        $details = ['keys' => $changed, 'mail_route_changed' => true, 'routes' => $routes];
        if ($reason !== null) {
            $details['reason'] = $reason;
        }
        SecurityLog::record('settings.updated', Organization::id(), $details);
    }

    private static function read(Settings $settings, string $key): string
    {
        try {
            return $settings->string($key);
        } catch (Throwable) {
            return '';
        }
    }
}
