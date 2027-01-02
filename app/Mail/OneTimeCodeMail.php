<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;

/**
 * Einmalcode für den Zugang (Auflage 9): Code nur im Text, nicht im Betreff; ohne Link und ohne Klasse.
 */
final class OneTimeCodeMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly string $code,
        public readonly int $minutes,
    ) {}

    protected function template(): array
    {
        return ['anmeldecode', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return ['code' => $this->code, 'minuten' => (string) $this->minutes];
    }

    /** Der Code gilt nur Minuten: Die Person fordert ihn neu an. */
    public function mayWait(): bool
    {
        return false;
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
