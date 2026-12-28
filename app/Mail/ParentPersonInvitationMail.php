<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;

/**
 * Einladung an eine zweite erziehungsberechtigte Person (#846, Auflage 2218): nur Link und Gültigkeit. Kein Name, kein Kind, keine Klasse,
 * kein Code; die Adresse kann einen Tippfehler haben. Betreff und Text nennen darum auch den Übertritt nicht.
 */
final class ParentPersonInvitationMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly string $link,
        public readonly string $validUntil,
    ) {}

    protected function template(): array
    {
        return ['eltern-person-einladung', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return ['link' => $this->link, 'gueltig_bis' => $this->validUntil, 'schutzhinweis' => self::notice($this->validUntil)];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::ParentAccess;
    }

    public static function notice(string $validUntil): string
    {
        return "Den Code dazu erhalten Sie direkt von der Person, die Ihre Adresse angegeben hat. Er steht nie in dieser E-Mail. Der Link gilt bis {$validUntil}.\n\n"
            .'Haben Sie keinen Code erhalten oder die E-Mail nicht erwartet? Dann löschen Sie sie bitte. Ohne Code geschieht nichts.';
    }
}
