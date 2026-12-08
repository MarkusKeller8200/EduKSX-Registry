<?php

namespace App\Mail;

use App\Support\RegistrySettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Einladung zu einem Konto der Verwaltung (#43): Link zum Setzen des Passworts statt Passwort im Klartext. Über die
 * Warteschlange (Mail::queue bzw. SendTransitionMail) und verschlüsselt (der Link stünde sonst im Klartext in der
 * Tabelle jobs). Kein ShouldQueue, damit der Versandauftrag der Primar-Einladung (#111) sie direkt senden kann.
 */
final class AccountInvitationMail extends Mailable implements ShouldBeEncrypted
{
    use Queueable;

    public function __construct(
        public readonly string $accountName,
        public readonly string $link,
        public readonly string $validUntil,
        // Schulverwaltung einer Primarschulgemeinde (#111): Gemeinde und, bei der ersten Einladung, der Lieferauftrag
        public readonly ?string $municipality = null,
        public readonly ?string $roundName = null,
        public readonly ?string $dueOn = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->municipality !== null
            ? 'Einladung: Liste der 6. Klassen für die Sekundarschule'
            : 'Ihr Konto für die Verwaltung Übertritt der Sekundarschule');
    }

    public function content(): Content
    {
        return new Content(text: $this->municipality !== null ? 'mail.account-invitation-primary' : 'mail.account-invitation', with: [
            'school' => RegistrySettings::school()['name'],
            'contact' => (string) config('registry.contact.office'),
        ]);
    }
}
