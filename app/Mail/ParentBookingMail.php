<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Bestätigung einer Buchung bzw. Absage eines Gesprächsfensters (#227 E4, Auflagen 740, 748): reine Text-Mail an eine
 * bestätigte Adresse, je Person eine eigene Mail. Nur Anrede mit dem Vornamen und Termin (Datum und Zeit, kein Ort);
 * kein Link, kein Name des Kindes, keine Klasse, kein Code, kein Ortsname. Erzeugt nur durch App\Jobs\SendParentMail.
 */
final class ParentBookingMail extends Mailable
{
    use RoutedMail;

    public const SUBJECT = 'Gesprächstermin Übertritt';

    public function __construct(
        public readonly ?string $firstName,
        public readonly ?string $appointment,
        public readonly bool $cancelled,
        public readonly int $changeHours,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::SUBJECT);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.parent-booking', with: [
            'greeting' => ParentAccessMail::greeting($this->firstName),
        ]);
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::ParentAccess;
    }
}
