<?php

namespace App\Mail;

use App\Support\RegistrySettings;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Lieferauftrag bzw. Erinnerung an die Schulverwaltung einer Primarschulgemeinde mit bestehendem Konto (#111,
 * Auflage 254): Einschulung, Gemeinde, Frist und Link zur Übersicht /primar – ohne Kinderdaten.
 */
final class DeliveryInvitationMail extends Mailable
{
    public function __construct(
        public readonly string $accountName,
        public readonly string $municipality,
        public readonly string $roundName,
        public readonly string $dueOn,
        public readonly string $link,
        public readonly bool $reminder = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: ($this->reminder ? 'Erinnerung: ' : '').'Liste der 6. Klassen bis '.$this->dueOn.' ('.$this->municipality.')');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.delivery-invitation', with: [
            'school' => RegistrySettings::school()['name'],
            'contact' => (string) config('registry.contact.office'),
        ]);
    }
}
