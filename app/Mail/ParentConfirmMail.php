<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Bestätigung der Mailadresse einer erziehungsberechtigten Person (#224 E1a, Auflagen 740, 747): reine Text-Mail, nur
 * Anrede mit dem Vornamen der Empfängerin bzw. des Empfängers. Kein Name des Kindes, keine Klasse, kein Code, kein
 * Ortsname und kein Name der Schule im Text. Der Link (Token im URL-Fragment) bestätigt erst per Knopf.
 * Erzeugt nur durch App\Jobs\SendParentMail.
 */
final class ParentConfirmMail extends Mailable
{
    use RoutedMail;

    public const SUBJECT = 'Bitte bestätigen Sie Ihre E-Mail-Adresse';

    public function __construct(
        public readonly ?string $firstName,
        public readonly string $link,
        public readonly int $hours,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::SUBJECT);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.parent-confirm', with: [
            'greeting' => ParentAccessMail::greeting($this->firstName),
        ]);
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::ParentAccess;
    }
}
