<?php

namespace App\Mail;

use App\Support\RegistrySettings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Einladung der Eltern zum Zweitgespräch per E-Mail (#230, Auflagen 724–727): nur mit eingeschalteter Elternmail
 * (`registry.parent_mail.enabled`, wie Z6, erst nach den Mail-Auflagen 286/287/558). Reine Text-Mail ohne Link, ohne
 * Namen des Kindes, ohne Abteilung oder Elternerklärung: nur Termin, Ort und Kontakt der Schule.
 */
final class SecondTalkInvitationMail extends Mailable
{
    use Queueable;
    use RoutedMail;

    public const SUBJECT = 'Einladung zum Gespräch zum Übertritt';

    public function __construct(
        public readonly string $scheduledLabel,
        public readonly string $place,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::SUBJECT);
    }

    public function content(): Content
    {
        $school = RegistrySettings::school();

        return new Content(text: 'mail.second-talk-invitation', with: [
            'school' => $school['name'],
            'contact' => trim(implode(', ', array_filter([$school['office'], $school['phone'], $school['email']]))),
        ]);
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Parents;
    }
}
