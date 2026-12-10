<?php

namespace App\Mail;

use App\Support\RegistrySettings;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Erinnerung an die Klassenlehrperson vor der Frist (Story G2, #20). Wie die Einladung ohne Kindernamen und ohne Anzahl
 * Kinder; ohne Link (gespeichert ist nur der Hash), Verweis auf die Einladung.
 */
final class ReminderMail extends Mailable
{
    use RoutedMail;

    public function __construct(
        public readonly string $teacherName,
        public readonly string $className,
        public readonly string $schoolName,
        public readonly string $dueOn,
        public readonly string $invitedOn,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Erinnerung: Übertritt in die Sekundarstufe, Klasse '.$this->className.', '.$this->schoolName);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.reminder', with: [
            'contact' => (string) config('registry.contact.office'),
            'school' => RegistrySettings::school()['name'],
        ]);
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Reminders;
    }
}
