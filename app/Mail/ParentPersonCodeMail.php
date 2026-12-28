<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;

/**
 * Code einer Einladung (#846, Auflage 2218), auf Wunsch nur an die bestätigte Adresse der einladenden Person. Kein Link, kein Name der
 * eingeladenen Person, kein Kind; der Code steht nie im Betreff.
 */
final class ParentPersonCodeMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly ?string $firstName,
        #[\SensitiveParameter]
        public readonly string $code,
        public readonly string $validUntil,
    ) {}

    protected function template(): array
    {
        return ['eltern-person-code', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return ['anrede' => ParentAccessMail::greeting($this->firstName), 'code' => $this->code, 'gueltig_bis' => $this->validUntil, 'schutzhinweis' => self::notice($this->validUntil)];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::ParentAccess;
    }

    public static function notice(string $validUntil): string
    {
        return "Bitte geben Sie den Code nur der eingeladenen Person weiter, am besten persönlich oder am Telefon. Leiten Sie diese E-Mail nicht weiter. Der Code gilt bis {$validUntil}.\n\n"
            .'Haben Sie niemanden eingeladen? Dann melden Sie sich bitte bei der Schule.';
    }
}
