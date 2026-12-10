<?php

namespace App\Mail;

use App\Support\RegistrySettings;
use App\Transition\Delivery\InvitationText;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Lieferauftrag bzw. Erinnerung an die Schulverwaltung einer Primarschulgemeinde mit bestehendem Konto (#111,
 * Auflage 254): Einschulung, Gemeinde, Frist und Link zur Übersicht /primar – ohne Kinderdaten.
 */
final class DeliveryInvitationMail extends Mailable
{
    use RoutedMail;

    public function __construct(
        public readonly string $accountName,
        public readonly string $municipality,
        public readonly string $roundName,
        public readonly string $dueOn,
        public readonly string $link,
        public readonly bool $reminder = false,
        // bearbeiteter Einladungstext (#157) mit Platzhaltern; null = fester Text
        public readonly ?string $customSubject = null,
        public readonly ?string $customText = null,
    ) {}

    public function envelope(): Envelope
    {
        if ($this->customSubject !== null) {
            return new Envelope(subject: InvitationText::subject($this->customSubject, $this->values()));
        }

        return new Envelope(subject: ($this->reminder ? 'Erinnerung: ' : '').'Liste der 6. Klassen bis '.$this->dueOn.' ('.$this->municipality.')');
    }

    public function content(): Content
    {
        if ($this->customText !== null) {
            $access = 'Zur Übersicht Ihrer Aufträge (Anmeldung mit Ihrem Konto): '.$this->link;

            return new Content(text: 'mail.custom-text', with: ['body' => InvitationText::render($this->customText, $this->values(), $access)]);
        }

        return new Content(text: 'mail.delivery-invitation', with: [
            'school' => RegistrySettings::school()['name'],
            'contact' => (string) config('registry.contact.office'),
        ]);
    }

    /** @return array<string, string> */
    private function values(): array
    {
        return [
            'name' => $this->accountName,
            'gemeinde' => $this->municipality,
            'schule' => RegistrySettings::school()['name'],
            'einschulung' => $this->roundName,
            'frist' => $this->dueOn,
            'kontakt' => (string) config('registry.contact.office'),
        ];
    }

    /** Erinnerung (reminder) oder erste Einladung. */
    public function mailGroup(): MailGroup
    {
        return $this->reminder ? MailGroup::Reminders : MailGroup::Invitations;
    }
}
