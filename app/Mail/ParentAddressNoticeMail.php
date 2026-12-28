<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;

/**
 * Hinweis an die Klassenlehrperson: Die Verwaltung hat eine neue E-Mail-Adresse von Eltern übernommen, sie ist neu zu
 * bestätigen (#723, Auflage 2152). Ohne Kind, Person, Klasse und Adresse; ohne Link, Verweis auf die Einladung.
 */
final class ParentAddressNoticeMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly string $teacherName,
        public readonly string $invitedOn,
    ) {}

    protected function template(): array
    {
        return ['elternadresse-klp', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return [
            'name' => $this->teacherName,
            'eingeladen_am' => $this->invitedOn,
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Notices;
    }
}
