<?php

namespace App\Mail;

use App\Support\RegistrySettings;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Einladung an die Klassenlehrperson (Story C1, Auflage 9): Zweck, Frist, persönlicher Link, Hinweis auf den
 * Einmalcode, Kontakt. Ohne Kindernamen und ohne Anzahl Kinder.
 */
final class InvitationMail extends Mailable
{
    use RoutedMail;

    public function __construct(
        public readonly string $teacherName,
        public readonly string $className,
        public readonly string $schoolName,
        public readonly string $link,
        public readonly string $dueOn,
        public readonly string $validUntil,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Übertritt in die Sekundarstufe: Ihre Klasse '.$this->className.', '.$this->schoolName);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.invitation', with: [
            'contact' => (string) config('registry.contact.office'),
            'school' => RegistrySettings::school()['name'],
        ]);
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Invitations;
    }
}
