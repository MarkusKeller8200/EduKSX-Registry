<?php

namespace App\Mail;

use App\Mail\Templates\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/**
 * Mitteilung nach der Änderung der E-Mail-Adresse einer Klassenlehrperson (#85, Auflage 137), ohne Link und ohne neue
 * Adresse, ohne Kindernamen: `teacher` an die bisherige Adresse, `office` an die Funktionsadresse der Verwaltung.
 */
final class TeacherEmailChangedMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    /** @param  list<string>  $classNames */
    public function __construct(
        public readonly string $recipient,
        public readonly string $teacherName,
        public readonly array $classNames,
        public readonly string $changedBy,
        public readonly int $newLinks = 0,
    ) {}

    protected function template(): array
    {
        return ['klp-adresse', $this->recipient === 'office' ? 'office' : 'teacher'];
    }

    protected function templateValues(): array
    {
        return [
            'name' => $this->teacherName,
            'klassen_hinweis' => $this->classNames === [] ? '' : ' (Klasse '.implode(', ', $this->classNames).')',
            'geaendert_von' => $this->changedBy,
            'hinweis_neuer_link' => $this->newLinks > 0 ? ' Ein neuer Link ging an die neue Adresse.' : '',
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
