<?php

namespace App\Mail;

use App\Support\RegistrySettings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Mitteilung über eine neue Anfrage für ein Zweitgespräch (#229, Auflage 719) an die zuständige Schulleitung bzw. die
 * Verwaltung Sek: reine Text-Mail ohne Personendaten (kein Kind, keine Klasse, keine Nachricht), mit Link auf die
 * Übersicht der Anfragen. Der Link führt auf eine Seite mit Anmeldung, er ist kein Zugangslink.
 */
final class SecondTalkRequestMail extends Mailable
{
    use Queueable;
    use RoutedMail;

    public const SUBJECT = 'Neue Anfrage für ein Zweitgespräch';

    public function __construct(public readonly string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::SUBJECT);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.second-talk-request', with: [
            'school' => RegistrySettings::school()['name'],
        ]);
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Notices;
    }
}
