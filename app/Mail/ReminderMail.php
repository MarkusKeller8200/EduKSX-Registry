<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;

/**
 * Erinnerung an die Klassenlehrperson vor der Frist (Story G2, #20). Wie die Einladung ohne Kindernamen und ohne Anzahl
 * Kinder; ohne Link (gespeichert ist nur der Hash), Verweis auf die Einladung.
 */
final class ReminderMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly string $teacherName,
        public readonly string $className,
        public readonly string $schoolName,
        public readonly string $dueOn,
        public readonly string $invitedOn,
    ) {}

    protected function template(): array
    {
        return ['erinnerung-klp', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return [
            'name' => $this->teacherName,
            'klasse' => $this->className,
            'schulhaus' => $this->schoolName,
            'frist' => $this->dueOn,
            'eingeladen_am' => $this->invitedOn,
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Reminders;
    }
}
