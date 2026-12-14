<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;

/**
 * Lieferauftrag bzw. Erinnerung an die Schulverwaltung einer Primarschulgemeinde mit bestehendem Konto (#111,
 * Auflage 254): Einschulung, Gemeinde, Frist und Link zur Übersicht /primar – ohne Kinderdaten.
 */
final class DeliveryInvitationMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly string $accountName,
        public readonly string $municipality,
        public readonly string $roundName,
        public readonly string $dueOn,
        public readonly string $link,
        public readonly bool $reminder = false,
        // bearbeiteter Einladungstext (#157) mit Platzhaltern; null = fester Text
        public readonly ?string $customSubject = null,
        public readonly ?string $customText = null,
    ) {}

    protected function template(): array
    {
        if ($this->reminder) {
            return ['erinnerung-liste', MailTemplateCatalog::STANDARD];
        }

        return [$this->customText !== null ? 'einladung-primar' : 'liste-einladung', MailTemplateCatalog::STANDARD];
    }

    /**
     * Bearbeiteter Einladungstext aus dem Dialog «Einladen» (#157) statt der gespeicherten Vorlage.
     *
     * @return array{subject: string|null, body: string|null}|null
     */
    protected function customTexts(): ?array
    {
        return ! $this->reminder && $this->customText !== null ? ['subject' => (string) $this->customSubject, 'body' => $this->customText] : null;
    }

    protected function templateValues(): array
    {
        return [
            'name' => $this->accountName,
            'gemeinde' => $this->municipality,
            'einschulung' => $this->roundName,
            'frist' => $this->dueOn,
            'link' => $this->link,
            'zugang' => 'Zur Übersicht Ihrer Aufträge (Anmeldung mit Ihrem Konto): '.$this->link,
        ];
    }

    /** Erinnerung (reminder) oder erste Einladung. */
    public function mailGroup(): MailGroup
    {
        return $this->reminder ? MailGroup::Reminders : MailGroup::Invitations;
    }
}
