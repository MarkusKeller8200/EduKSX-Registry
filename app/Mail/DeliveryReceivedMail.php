<?php

namespace App\Mail;

use App\Support\RegistrySettings;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Mitteilung an die Funktionsadresse der Sek, dass eine Primarschulgemeinde ihre Liste geliefert hat (#111,
 * Auflage 254): nur Gemeinde, Einschulung, Datum und Anzahl Klassen und Kinder, keine Namen.
 */
final class DeliveryReceivedMail extends Mailable
{
    use RoutedMail;

    public function __construct(
        public readonly string $municipality,
        public readonly string $roundName,
        public readonly string $deliveredOn,
        public readonly int $classes,
        public readonly int $students,
        public readonly string $link,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Liste geliefert: '.$this->municipality);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.delivery-received', with: [
            'school' => RegistrySettings::school()['name'],
        ]);
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Notices;
    }
}
