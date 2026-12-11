<?php

namespace App\Mail;

use App\Support\RegistrySettings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * PDF des Zuteilungsentscheids an eine erziehungsberechtigte Person (#205, Paket Z6, Auflagen 624, 627, 629): reine
 * Text-Mail ohne Link; neutraler Betreff ohne Namen und ohne Dokumentart (ZE1 und ZE2 gleich, damit der Betreff keine
 * Nichteinigung verrät); Anhang nur das bereits mit Passwort verschlüsselte PDF unter neutralem Dateinamen. Das Passwort
 * steht nie in der Mail. Erzeugt und gesendet nur durch App\Transition\Process\ParentDecisionMail (sofort, nicht über
 * die Warteschlange). Die Mail kennt nur die fertigen Bytes, nie ein Formular oder die Rückseite.
 */
final class DecisionPdfParentsMail extends Mailable
{
    use Queueable;
    use RoutedMail;

    public const SUBJECT = 'Dokument zum Übertritt in die Sekundarschule';

    public const FILENAME = 'uebertritt-dokument.pdf';

    public function __construct(
        /** bereits verschlüsseltes PDF (AES-256) */
        private readonly string $encryptedPdf,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::SUBJECT);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.decision-pdf-parents', with: [
            'school' => RegistrySettings::school()['name'],
        ]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $bytes = $this->encryptedPdf;

        return [Attachment::fromData(fn (): string => $bytes, self::FILENAME)->withMime('application/pdf')];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Parents;
    }
}
