<?php

namespace App\Mail;

use App\Support\RegistrySettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Passwort zurückgesetzt durch die Schulverwaltung der eigenen Primarschulgemeinde (#159 Teil A, Auflage 433): Link
 * zum Setzen eines neuen Passworts; der zweite Faktor bleibt. Über die Warteschlange (Mail::queue) und verschlüsselt,
 * damit der Link nicht im Klartext in der Tabelle jobs steht.
 */
final class PrimaryPasswordResetMail extends Mailable implements ShouldBeEncrypted
{
    use Queueable;
    use RoutedMail;

    public function __construct(
        public readonly string $accountName,
        public readonly string $municipality,
        public readonly string $link,
        public readonly string $validUntil,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Ihr Passwort wurde zurückgesetzt');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.primary-password-reset', with: [
            'school' => RegistrySettings::school()['name'],
            'contact' => (string) config('registry.contact.office'),
        ]);
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
