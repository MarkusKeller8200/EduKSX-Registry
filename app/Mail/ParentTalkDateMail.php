<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;

/**
 * Datum des Standortgesprächs an die Eltern (#744, U103): nur Anrede und Datum. Kein Link, kein Kind, keine Klasse und nicht, worum
 * es im Gespräch geht; Zeit und Ort teilt die Klassenlehrperson selbst mit.
 */
final class ParentTalkDateMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly ?string $firstName,
        public readonly string $date,
    ) {}

    protected function template(): array
    {
        return ['eltern-standortgespraech', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return ['anrede' => ParentAccessMail::greeting($this->firstName), 'datum' => $this->date];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::ParentAccess;
    }
}
