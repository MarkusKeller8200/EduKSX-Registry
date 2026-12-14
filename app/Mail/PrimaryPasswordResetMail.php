<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Mail\Mailable;

/**
 * Passwort zurückgesetzt durch die Schulverwaltung der eigenen Primarschulgemeinde (#159 Teil A, Auflage 433): Link
 * zum Setzen eines neuen Passworts; der zweite Faktor bleibt. Über die Warteschlange (Mail::queue) und verschlüsselt,
 * damit der Link nicht im Klartext in der Tabelle jobs steht.
 */
final class PrimaryPasswordResetMail extends Mailable implements ShouldBeEncrypted
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly string $accountName,
        public readonly string $municipality,
        public readonly string $link,
        public readonly string $validUntil,
    ) {}

    protected function template(): array
    {
        return ['passwort-primar', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return [
            'name' => $this->accountName,
            'gemeinde' => $this->municipality,
            'gueltig_bis' => $this->validUntil,
            'zugang' => "{$this->link}\n\nDer Link gilt bis {$this->validUntil} und nur einmal. Ihr zweiter Faktor (Authenticator-App) bleibt unverändert. Bitte leiten Sie diese E-Mail nicht weiter.",
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
