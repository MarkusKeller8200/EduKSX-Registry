<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;

/**
 * Zugangslink des Elternzugangs (#224 E1b, Auflagen 740, 747): Mail, nur Anrede mit dem Vornamen der
 * Empfängerin bzw. des Empfängers, Link (Token im URL-Fragment), Gültigkeit und Hinweis auf den Code vom Brief. Kein
 * Name des Kindes, keine Klasse, kein Code. Schluss mit der Signatur der Schulverwaltung Primar der Gemeinde (#315,
 * Auflage 1201). Nur an eine bestätigte Adresse (App\Jobs\SendParentMail prüft beim Senden erneut).
 */
final class ParentAccessMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public const SUBJECT = 'Ihr Zugang zum Übertritt';

    public function __construct(
        public readonly ?string $firstName,
        public readonly string $link,
        public readonly string $validUntil,
        /** Anmeldung ohne Brief (#745): eigener Wortlaut, ohne den Zweck zu nennen */
        public readonly bool $withoutLetter = false,
    ) {}

    protected function template(): array
    {
        return ['eltern-zugang', $this->withoutLetter ? MailTemplateCatalog::WITHOUT_LETTER : MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return ['anrede' => self::greeting($this->firstName), 'link' => $this->link, 'gueltig_bis' => $this->validUntil, 'schutzhinweis' => self::accessNotice($this->validUntil, $this->withoutLetter)];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::ParentAccess;
    }

    /** Fester Hinweis zum Zugangslink (Auflagen 1120, 1202): Code nie per Mail, Gültigkeit, nicht weiterleiten. */
    public static function accessNotice(string $validUntil, bool $withoutLetter = false): string
    {
        if ($withoutLetter) {
            return "Zum Anmelden fordern Sie auf der Seite einen kurzen Code per E-Mail an. Einen Brief brauchen Sie nicht. Sie haben diesen Weg gewünscht; er ist freiwillig. Möchten Sie lieber einen Code per Brief, melden Sie sich bei der Klassenlehrperson.\n\n"
                ."Wer Ihr Postfach lesen kann, kann sich anmelden. Liest noch jemand mit, melden Sie sich bitte bei der Klassenlehrperson.\n\n"
                ."Der Link gilt bis {$validUntil}. Er gilt nur für Sie. Bitte leiten Sie diese E-Mail nicht weiter.";
        }

        return "Zum Anmelden brauchen Sie zusätzlich den Code vom Brief der Schule. Danach erhalten Sie bei jeder Anmeldung einen kurzen Code per E-Mail. Der Code vom Brief steht nie in einer E-Mail.\n\n"
            ."Der Link gilt bis {$validUntil}. Er gilt nur für Sie. Bitte leiten Sie diese E-Mail nicht weiter.";
    }

    /** «Guten Tag Erika» bzw. «Guten Tag» ohne Vornamen (nie der Nachname, nie das Kind). */
    public static function greeting(?string $firstName): string
    {
        $name = trim((string) $firstName);

        return $name !== '' ? 'Guten Tag '.$name : 'Guten Tag';
    }
}
