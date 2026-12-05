<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Einladung zu einem Konto der Verwaltung (#43): Link zum Setzen des Passworts statt Passwort im Klartext. Über die
 * Warteschlange und verschlüsselt (der Link stünde sonst im Klartext in der Tabelle jobs).
 */
final class AccountInvitationMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $accountName,
        public readonly string $link,
        public readonly string $validUntil,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Ihr Konto für die Verwaltung Übertritt der Sekundarschule');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.account-invitation', with: [
            'school' => (string) config('registry.contact.school'),
            'contact' => (string) config('registry.contact.office'),
        ]);
    }
}
