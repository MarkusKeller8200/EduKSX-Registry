<?php

namespace App\Mail;

use App\Transition\Parents\Slots\AppointmentIcs;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Terminbestätigung mit Kalenderdatei (#292, Paket L6, Entscheid F5, Auflagen 1130, 1131): reine Text-Mail an eine
 * bestätigte Adresse, je Person eine eigene Mail. Anrede mit dem Vornamen, Termin (Datum, Zeit, Ort) und die ICS-Datei
 * (App\Transition\Parents\Slots\AppointmentIcs); kein Link, kein Name des Kindes, keine Klasse, kein Code. Erzeugt nur
 * durch App\Jobs\SendParentMail.
 */
final class ParentAppointmentMail extends Mailable
{
    use RoutedMail;

    public const SUBJECT = 'Bestätigung Gesprächstermin Übertritt';

    public function __construct(
        public readonly ?string $firstName,
        public readonly string $appointment,
        #[\SensitiveParameter]
        public readonly string $ics,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::SUBJECT);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.parent-appointment', with: [
            'greeting' => ParentAccessMail::greeting($this->firstName),
        ]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn (): string => $this->ics, AppointmentIcs::FILENAME)
                ->withMime('text/calendar; charset=utf-8; method=PUBLISH'),
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::ParentAccess;
    }
}
