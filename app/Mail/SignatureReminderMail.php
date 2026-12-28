<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use App\Signature\DigitalSignature;
use Illuminate\Mail\Mailable;

/**
 * Erinnerung an fehlende Unterschriften der Eltern vor der Frist (#326, U69, Auflage 1239): an die Klassenlehrperson,
 * nur mit der Zahl der Kinder ohne Unterschrift, ohne Namen; welche Kinder es sind, zeigt die Checkliste hinter dem
 * persönlichen Link. Ohne Link (gespeichert ist nur der Hash), Verweis auf die Einladung.
 */
final class SignatureReminderMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly string $teacherName,
        public readonly string $className,
        public readonly string $schoolName,
        public readonly string $dueOn,
        public readonly int $missing,
        public readonly string $invitedOn,
    ) {}

    protected function template(): array
    {
        return ['erinnerung-unterschriften', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return [
            'name' => $this->teacherName,
            'klasse' => $this->className,
            'schulhaus' => $this->schoolName,
            'frist' => $this->dueOn,
            'kinder' => (string) $this->missing,
            'eingeladen_am' => $this->invitedOn,
            'papierhinweis' => DigitalSignature::paperHint(),
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Reminders;
    }
}
