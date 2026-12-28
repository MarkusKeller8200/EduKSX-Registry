<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;

/**
 * Erinnerung an nahe Termine der Klassenlehrperson vor den Formularen (Schlusstest): voraussichtliche Zuteilung und
 * Übertrittsempfehlung. Je Zeile Datum, Aufgabe und Zahl der offenen Kinder, ohne Namen und ohne Link (gespeichert ist nur
 * der Hash), Verweis auf die Einladung.
 */
final class TaskReminderMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly string $teacherName,
        public readonly string $className,
        public readonly string $schoolName,
        public readonly string $deadlines,
        public readonly string $invitedOn,
    ) {}

    protected function template(): array
    {
        return ['erinnerung-klp-termine', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return [
            'name' => $this->teacherName,
            'klasse' => $this->className,
            'schulhaus' => $this->schoolName,
            'fristen' => $this->deadlines,
            'eingeladen_am' => $this->invitedOn,
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Reminders;
    }
}
