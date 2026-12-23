<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/**
 * Mitteilung an die Funktionsadresse der Sek (#159 Teil A): die Schulverwaltung einer Primarschulgemeinde hat eine
 * neue Person erfasst, die auf Bestätigung wartet. Nur die Gemeinde und der Link auf «Schulen erfassen», keine Namen,
 * Adressen oder Notizen (Auflage 431).
 */
final class PrimaryStaffPendingMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly string $municipality,
        public readonly string $link,
    ) {}

    protected function template(): array
    {
        return ['primar-wartet', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return ['gemeinde' => $this->municipality, 'link' => $this->link];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
