<?php

namespace App\Mail;

/**
 * Mailarten für den Versand je Verbindung (#131, Plan p131, Auflagen 550–559). Jede Mail von registry gehört zu genau
 * einer Gruppe (`RoutedMail`); die Administration ordnet einer Gruppe eine aktive, geprüfte Verbindung zu
 * (Einstellung `mail.route.<gruppe>`), sonst gilt die Standard-Verbindung bzw. die Server-Einstellung (`MailRouting`).
 *
 * - «Anmeldung und Konto» ist nie zuordenbar (Auflage 550): Einmalcodes, Passwort und Kontoeinladungen gehen immer
 *   über die Standard-Verbindung, sonst über die Server-Einstellung.
 * - «Einladungen» und «Erinnerungen» enthalten Zugangslinks: zuordenbar nur ausserhalb der Produktion, bis Auflage 286
 *   umgesetzt ist (Auflage 551, Entscheid Markus 10.12.2026). Wie AD12: erlaubt nur in local, staging und testing, damit
 *   auch eine falsch benannte Produktion sperrt.
 * - «Dokumente an Eltern» (#205, Z6): PDF des Zuteilungsentscheids mit Passwort an die Erziehungsberechtigten;
 *   wie Linkmails nur ausserhalb der Produktion zuordenbar (Auflage 627), in Produktion immer die Standard-Verbindung.
 * - «Elternzugang» (#224, Paket E): Bestätigung der Adresse, Zugangslinks und Einladungen an die Eltern; Mails mit
 *   Zugangslinks, darum wie «Einladungen» nur ausserhalb der Produktion zuordenbar (Auflage 551).
 * - Nicht in einer Gruppe: die Testmail von eduksx/core und die Demo-Meldung (Server, Auflage 470).
 */
enum MailGroup: string
{
    case Account = 'account';
    case Invitations = 'invitations';
    case Reminders = 'reminders';
    case Notices = 'notices';
    case Parents = 'parents';
    case ParentAccess = 'parent_access';

    /** Umgebungen, in denen Mails mit Zugangslinks umgeleitet werden dürfen, solange Auflage 286 offen ist. */
    public const LINK_ROUTING_ENVIRONMENTS = ['local', 'staging', 'testing'];

    public function label(): string
    {
        return match ($this) {
            self::Account => 'Anmeldung und Konto',
            self::Invitations => 'Einladungen',
            self::Reminders => 'Erinnerungen',
            self::Notices => 'Mitteilungen',
            self::Parents => 'Dokumente an Eltern',
            self::ParentAccess => 'Elternzugang',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Account => 'Einmalcodes, Passwort, Konten und Rollen.',
            self::Invitations => 'Zugänge der Klassenlehrpersonen und Einladungen der Schulverwaltungen Primar.',
            self::Reminders => 'Erinnerungen an Fristen.',
            self::Notices => 'Eingang der Listen, Mitteilungen zum zweiten Gespräch und Einladungen zu Gesprächsterminen.',
            self::Parents => 'Zuteilungsentscheid als PDF mit Passwort auf Wunsch der Eltern.',
            self::ParentAccess => 'Bestätigung der Adresse, Zugangslinks und Einladungen an die Eltern.',
        };
    }

    /** Schlüssel der Einstellung mit der zugeordneten Verbindung; null = nicht zuordenbar. */
    public function settingKey(): ?string
    {
        return $this === self::Account ? null : 'mail.route.'.$this->value;
    }

    /** Darf die Administration dieser Gruppe eine eigene Verbindung zuordnen (Auflagen 550, 551)? */
    public function routable(): bool
    {
        return match ($this) {
            self::Account => false,
            self::Invitations, self::Reminders, self::Parents, self::ParentAccess => app()->environment(self::LINK_ROUTING_ENVIRONMENTS) === true,
            self::Notices => true,
        };
    }

    /** Grund, wenn nicht zuordenbar (Anzeige). */
    public function lockedReason(): ?string
    {
        if ($this->routable()) {
            return null;
        }

        return match ($this) {
            self::Account => 'Immer über die Standard-Verbindung.',
            self::Parents, self::ParentAccess => 'Mails an Eltern gehen bis auf Weiteres über die Standard-Verbindung.',
            default => 'Mails mit Zugangslinks gehen bis auf Weiteres über die Standard-Verbindung.',
        };
    }

    /** @return list<self> */
    public static function assignable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $group): bool => $group->settingKey() !== null));
    }
}
