<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/**
 * Direkt angelegtes Konto oder geänderte Adresse (#593): Link zum Bestätigen der E-Mail-Adresse. Nennt weder das Startpasswort noch die Rolle,
 * weil die Mail bei einem Tippfehler Dritte erreicht (Auflage 1647).
 */
final class AccountConfirmationMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly string $accountName,
        public readonly string $link,
        public readonly string $validUntil,
        // Adresse eines benutzten Kontos geändert: Link setzt das neue Passwort, ohne Startpasswort
        public readonly bool $changed = false,
    ) {}

    protected function template(): array
    {
        return ['konto-bestaetigung', $this->changed ? 'changed' : MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return [
            'name' => $this->accountName,
            'gueltig_bis' => $this->validUntil,
            'zugang' => "{$this->link}\n\nDer Link gilt bis {$this->validUntil}. ".($this->changed ? 'Der zweite Faktor bleibt.' : 'Sie brauchen dazu das Startpasswort, das Sie von der Schule separat erhalten; es steht nie in einer E-Mail.').' Bitte leiten Sie diese E-Mail nicht weiter.',
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
