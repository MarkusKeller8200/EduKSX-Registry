<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;

/** Erinnerung an die verantwortliche Person der Einschulung vor nahen Fristen (#668), versandt durch SendScheduleReminder: nur Bezeichnung und Datum, keine Zahlen, keine Namen von Kindern oder Eltern. */
final class ScheduleReminderMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly string $name,
        public readonly string $roundName,
        public readonly string $deadlines,
        public readonly string $link,
    ) {}

    protected function template(): array
    {
        return ['erinnerung-fristen', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return ['name' => $this->name, 'einschulung' => $this->roundName, 'fristen' => $this->deadlines, 'link' => $this->link];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Reminders;
    }
}
