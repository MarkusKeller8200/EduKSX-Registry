<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;

/**
 * Einladung an die Klassenlehrperson (Story C1, Auflage 9): Zweck, Frist, persönlicher Link, Hinweis auf den
 * Einmalcode, Kontakt. Ohne Kindernamen und ohne Anzahl Kinder.
 */
final class InvitationMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly string $teacherName,
        public readonly string $className,
        public readonly string $schoolName,
        public readonly string $link,
        public readonly string $dueOn,
        public readonly string $validUntil,
    ) {}

    protected function template(): array
    {
        return ['zugang-klp', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return [
            'name' => $this->teacherName,
            'klasse' => $this->className,
            'schulhaus' => $this->schoolName,
            'frist' => $this->dueOn,
            'gueltig_bis' => $this->validUntil,
            'zugang' => "{$this->link}\n\nBeim Öffnen können Sie einen Code an diese E-Mail-Adresse anfordern. Der Link gilt bis {$this->validUntil}. Bitte leiten Sie ihn nicht weiter.",
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Invitations;
    }
}
