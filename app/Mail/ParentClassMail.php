<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;

/**
 * Hinweis auf die Klassenzuteilung im Elternzugang (#739, Auflage 2048): wie der Zugangslink, aber von der Sekundarschule. Nennt weder
 * das Kind noch die Klasse noch, dass es um die Klasse geht.
 */
final class ParentClassMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly ?string $firstName,
        public readonly string $link,
        public readonly string $validUntil,
    ) {}

    protected function template(): array
    {
        return ['eltern-klasse', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return [
            'anrede' => ParentAccessMail::greeting($this->firstName),
            'link' => $this->link,
            'gueltig_bis' => $this->validUntil,
            'schutzhinweis' => ParentAccessMail::accessNotice($this->validUntil),
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::ParentAccess;
    }
}
