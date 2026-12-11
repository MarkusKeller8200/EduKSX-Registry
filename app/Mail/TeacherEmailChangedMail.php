<?php

namespace App\Mail;

use App\Support\RegistrySettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Mitteilung nach der Änderung der E-Mail-Adresse einer Klassenlehrperson (#85, Auflage 137), ohne Link und ohne neue
 * Adresse, ohne Kindernamen: `teacher` an die bisherige Adresse, `office` an die Funktionsadresse der Verwaltung.
 */
final class TeacherEmailChangedMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use RoutedMail;

    /** @param  list<string>  $classNames */
    public function __construct(
        public readonly string $recipient,
        public readonly string $teacherName,
        public readonly array $classNames,
        public readonly string $changedBy,
        public readonly int $newLinks = 0,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->recipient === 'office'
            ? 'Übertritt: Adresse einer Klassenlehrperson geändert'
            : 'Übertritt in die Sekundarstufe: Ihre E-Mail-Adresse wurde geändert');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.teacher-email-changed', with: [
            'classesNote' => $this->classNames === [] ? '' : ' (Klasse '.implode(', ', $this->classNames).')',
            'school' => RegistrySettings::school()['name'],
            'contact' => (string) config('registry.contact.office'),
        ]);
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
