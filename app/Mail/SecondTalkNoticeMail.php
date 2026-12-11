<?php

namespace App\Mail;

use App\Support\RegistrySettings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Mitteilung zum zweiten Übertrittsgespräch (#114, Datenschutz-Auflage 263) an die Lehrperson der Sekundarschule und
 * die Primar-Klassenlehrpersonen: reine Text-Mail ohne Link; Betreff ohne Namen; Kind nur als «Vorname N.», dazu Klasse,
 * Schule, Termin, Ort und Lehrperson Sek. Kein «ZE2», keine Abteilung, Elternerklärung, Bemerkung oder Elternnamen.
 * Ohne Termin (#215, U51) heisst es «vorgesehen»; für das Vorgespräch nennt die Mail den Kontakt der jeweils anderen
 * Lehrperson (Name und dienstliche Adresse aus erlaubter Domain, Auflage 678); den Termin legt die Klassenlehrperson fest.
 * Versand über die Warteschlange mit dem Auftrag App\Jobs\SendSecondTalkNotice, der vorher den Zustand prüft
 * (Auflage 262); die Mail selbst wird dort direkt gesendet.
 */
final class SecondTalkNoticeMail extends Mailable
{
    use Queueable;
    use RoutedMail;

    public const FOR_SECONDARY = 'secondary';

    public const FOR_CLASS_TEACHER = 'class_teacher';

    /**
     * @param  string|null  $scheduledLabel  null = Termin noch offen (legt die Klassenlehrperson fest)
     * @param  list<string>  $contacts  Kontakt für das Vorgespräch («Name, Adresse»)
     */
    public function __construct(
        public readonly string $childLabel,
        public readonly string $className,
        public readonly string $schoolName,
        public readonly ?string $scheduledLabel,
        public readonly string $place,
        public readonly string $secondaryTeacher,
        public readonly bool $changed = false,
        public readonly string $audience = self::FOR_CLASS_TEACHER,
        public readonly array $contacts = [],
        public readonly bool $byTeacher = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Zweites Übertrittsgespräch – Klasse '.$this->className.', '.$this->schoolName);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.second-talk-notice', with: [
            'school' => RegistrySettings::school()['name'],
            'contact' => (string) config('registry.contact.office'),
        ]);
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Notices;
    }
}
