<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Zugangslink des Elternzugangs (#224 E1b, Auflagen 740, 747): reine Text-Mail, nur Anrede mit dem Vornamen der
 * Empfängerin bzw. des Empfängers, Link (Token im URL-Fragment), Gültigkeit und Hinweis auf den Code vom Brief. Kein
 * Name des Kindes, keine Klasse, kein Code, kein Ortsname und kein Name der Schule. Nur an eine bestätigte Adresse
 * (App\Jobs\SendParentMail prüft beim Senden erneut).
 */
final class ParentAccessMail extends Mailable
{
    use RoutedMail;

    public const SUBJECT = 'Ihr Zugang zum Übertritt';

    public function __construct(
        public readonly ?string $firstName,
        public readonly string $link,
        public readonly string $validUntil,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::SUBJECT);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.parent-access', with: [
            'greeting' => self::greeting($this->firstName),
        ]);
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::ParentAccess;
    }

    /** «Guten Tag Erika» bzw. «Guten Tag» ohne Vornamen (nie der Nachname, nie das Kind). */
    public static function greeting(?string $firstName): string
    {
        $name = trim((string) $firstName);

        return $name !== '' ? 'Guten Tag '.$name : 'Guten Tag';
    }
}
