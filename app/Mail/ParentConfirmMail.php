<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;

/**
 * Bestätigung der Mailadresse einer erziehungsberechtigten Person (#224 E1a, Auflagen 740, 747): reine Text-Mail, nur
 * Anrede mit dem Vornamen der Empfängerin bzw. des Empfängers. Kein Name des Kindes, keine Klasse, kein Code. Schluss
 * mit der Signatur der Schulverwaltung Primar der Gemeinde (#315, Entscheid Markus 14.12.2026, Auflage 1201). Der
 * Link (Token im URL-Fragment) bestätigt erst per Knopf.
 * Erzeugt nur durch App\Jobs\SendParentMail.
 */
final class ParentConfirmMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public const SUBJECT = 'Bitte bestätigen Sie Ihre E-Mail-Adresse';

    public function __construct(
        public readonly ?string $firstName,
        public readonly string $link,
        public readonly int $hours,
    ) {}

    protected function template(): array
    {
        return ['eltern-bestaetigen', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return ['anrede' => ParentAccessMail::greeting($this->firstName), 'link' => $this->link, 'stunden' => (string) $this->hours,
            'schutzhinweis' => "Der Link gilt {$this->hours} Stunden. Bitte leiten Sie diese E-Mail nicht weiter."];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::ParentAccess;
    }
}
