<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Mail\Mailable;

/**
 * Einladung zu einem Konto der Verwaltung (#43): Link zum Setzen des Passworts statt Passwort im Klartext. Über die
 * Warteschlange (Mail::queue bzw. SendTransitionMail) und verschlüsselt (der Link stünde sonst im Klartext in der
 * Tabelle jobs). Kein ShouldQueue, damit der Versandauftrag der Primar-Einladung (#111) sie direkt senden kann.
 */
final class AccountInvitationMail extends Mailable implements ShouldBeEncrypted
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly string $accountName,
        public readonly string $link,
        public readonly string $validUntil,
        // Schulverwaltung einer Primarschulgemeinde (#111): Gemeinde und, bei der ersten Einladung, der Lieferauftrag
        public readonly ?string $municipality = null,
        public readonly ?string $roundName = null,
        public readonly ?string $dueOn = null,
        // bearbeiteter Einladungstext (#157) mit Platzhaltern; null = fester Text
        public readonly ?string $customSubject = null,
        public readonly ?string $customText = null,
    ) {}

    protected function template(): array
    {
        if ($this->municipality === null) {
            return ['konto-einladung', MailTemplateCatalog::STANDARD];
        }

        return [$this->roundName !== null ? 'einladung-primar' : 'konto-primar', MailTemplateCatalog::STANDARD];
    }

    /**
     * Bearbeiteter Einladungstext aus dem Dialog «Einladen» (#157) statt der gespeicherten Vorlage.
     *
     * @return array{subject: string|null, body: string|null}|null
     */
    protected function customTexts(): ?array
    {
        return $this->customText !== null ? ['subject' => (string) $this->customSubject, 'body' => $this->customText] : null;
    }

    protected function templateValues(): array
    {
        return [
            'name' => $this->accountName,
            'gemeinde' => (string) $this->municipality,
            'einschulung' => (string) $this->roundName,
            'frist' => (string) $this->dueOn,
            'gueltig_bis' => $this->validUntil,
            'zugang' => $this->access(),
        ];
    }

    /** Link mit Gültigkeit und Hinweisen; setzt Registry immer ein (Pflicht-Platzhalter {zugang}). */
    private function access(): string
    {
        $note = "Der Link gilt bis {$this->validUntil} und nur einmal. Beim ersten Anmelden richten Sie den zweiten Faktor mit einer Authenticator-App ein. ";
        if ($this->municipality === null) {
            return "{$this->link}\n\n{$note}Bitte leiten Sie diese E-Mail nicht weiter.";
        }
        $access = "{$this->link}\n\n{$note}Danach finden Sie nach jeder Anmeldung die Übersicht Ihrer Aufträge. Bitte leiten Sie diese E-Mail nicht weiter; das Konto ist nur für Sie.";
        if ($this->roundName === null) {
            return $access;
        }

        // Einladung mit Lieferauftrag: Text kommt aus dem Dialog bzw. der Vorlage «Einladung Schulverwaltung Primar»
        return "Bitte setzen Sie über diesen Link Ihr Passwort:\n".$access
            ."\n\nHaben Sie kein Konto erwartet? Dann ignorieren Sie diese E-Mail.";   // Kontakt steht in der Vorlage
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
