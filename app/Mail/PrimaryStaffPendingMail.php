<?php

namespace App\Mail;

use App\Support\RegistrySettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Mitteilung an die Funktionsadresse der Sek (#159 Teil A): die Schulverwaltung einer Primarschulgemeinde hat eine
 * neue Person erfasst, die auf Bestätigung wartet. Nur die Gemeinde und der Link auf «Schulen erfassen», keine Namen,
 * Adressen oder Notizen (Auflage 431).
 */
final class PrimaryStaffPendingMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use RoutedMail;

    public function __construct(
        public readonly string $municipality,
        public readonly string $link,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Neue Person wartet auf Bestätigung ('.$this->municipality.')');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.primary-staff-pending', with: [
            'school' => RegistrySettings::school()['name'],
        ]);
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
