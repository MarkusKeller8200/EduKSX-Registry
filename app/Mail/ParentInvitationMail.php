<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Einladung zum Gespräch über den Übertritt (#226 E3, Auflagen 740, 747): reine Text-Mail an eine bestätigte Adresse,
 * je Person eine eigene Mail. Nur Anrede mit dem Vornamen, Termin (Datum und Zeit, kein Ort) bzw. «Bitte wählen Sie
 * online einen Termin» (nur mit freien Zeitfenstern, sonst «Die Klassenlehrperson teilt Ihnen den Termin mit»), Link zum Elternzugang und Hinweis auf den Code vom Brief. Kein Name des Kindes, keine Klasse,
 * keine Abteilung, kein Code, kein Ortsname. Erzeugt nur durch App\Jobs\SendParentMail.
 */
final class ParentInvitationMail extends Mailable
{
    use RoutedMail;

    public const SUBJECT = 'Einladung zum Gespräch Übertritt';

    public function __construct(
        public readonly ?string $firstName,
        public readonly string $link,
        public readonly string $validUntil,
        public readonly ?string $appointment,
        public readonly bool $changed,
        public readonly bool $canChoose = true,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::SUBJECT);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.parent-invitation', with: [
            'greeting' => ParentAccessMail::greeting($this->firstName),
        ]);
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::ParentAccess;
    }
}
