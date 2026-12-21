<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;

/**
 * Einmalcode zur Anmeldung im Elternzugang (#322, EduKSX-Architektur RO21 b, Auflage 7 des privacy-reviewer): reine
 * Text-Mail mit neutralem Betreff, nur Anrede mit dem Vornamen, Code, Gültigkeit und Schutzhinweis. Kein Link, kein Name
 * des Kindes, keine Klasse, keine Schule; der Code steht nie im Betreff (Vorschau). Nur an eine bestätigte Adresse;
 * erzeugt nur durch App\Jobs\SendParentMail, der den Code erst beim Senden bildet.
 */
final class ParentOneTimeCodeMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public const SUBJECT = 'Ihre Anmeldung zum Übertritt';

    public function __construct(
        public readonly ?string $firstName,
        #[\SensitiveParameter]
        public readonly string $code,
        public readonly int $minutes,
    ) {}

    protected function template(): array
    {
        return ['eltern-einmalcode', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return ['anrede' => ParentAccessMail::greeting($this->firstName), 'code' => $this->code, 'minuten' => (string) $this->minutes,
            'schutzhinweis' => self::notice($this->minutes)];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::ParentAccess;
    }

    /** Fester Hinweis (Auflage 7): Gültigkeit, nur einmal, Schule fragt nie danach, nicht angefordert → melden. */
    public static function notice(int $minutes): string
    {
        return "Der Code gilt {$minutes} Minuten und nur einmal. Geben Sie ihn nur auf der Anmeldeseite ein. Die Schule fragt Sie nie am Telefon oder per E-Mail nach diesem Code.\n\n"
            .'Haben Sie sich gerade nicht angemeldet? Dann kennt jemand Ihren Link und den Code vom Brief. Bitte melden Sie sich bei der Klassenlehrperson.';
    }
}
