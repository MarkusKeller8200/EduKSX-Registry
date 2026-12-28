<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;

/**
 * Hinweis auf eine Rückfrage der Verwaltung zu einem Formular (Schlusstest, Auflage 240): ohne Kind, Klasse und Grund; beides
 * steht hinter dem persönlichen Link. Ohne Link (gespeichert ist nur der Hash), Verweis auf die Einladung.
 */
final class QueryNoticeMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly string $teacherName,
        public readonly string $invitedOn,
    ) {}

    protected function template(): array
    {
        return ['rueckfrage-klp', MailTemplateCatalog::STANDARD];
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
