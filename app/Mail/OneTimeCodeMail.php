<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Einmalcode für den Zugang (Auflage 9): Code nur im Text, nicht im Betreff; ohne Link und ohne Klasse.
 */
final class OneTimeCodeMail extends Mailable
{
    use RoutedMail;

    public function __construct(
        public readonly string $code,
        public readonly int $minutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Ihr Anmeldecode für die Übertrittsformulare');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.one-time-code');
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
