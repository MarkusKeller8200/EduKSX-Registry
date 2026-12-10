<?php

namespace App\Mail;

use App\Support\RegistrySettings;
use App\Transition\Delivery\InvitationText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Einladung zu einem Konto der Verwaltung (#43): Link zum Setzen des Passworts statt Passwort im Klartext. Über die
 * Warteschlange (Mail::queue bzw. SendTransitionMail) und verschlüsselt (der Link stünde sonst im Klartext in der
 * Tabelle jobs). Kein ShouldQueue, damit der Versandauftrag der Primar-Einladung (#111) sie direkt senden kann.
 */
final class AccountInvitationMail extends Mailable implements ShouldBeEncrypted
{
    use Queueable;
    use RoutedMail;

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

    public function envelope(): Envelope
    {
        if ($this->customSubject !== null) {
            return new Envelope(subject: InvitationText::subject($this->customSubject, $this->values()));
        }

        return new Envelope(subject: $this->municipality !== null
            ? 'Einladung: Liste der 6. Klassen für die Sekundarschule'
            : 'Ihr Konto für die Verwaltung Übertritt der Sekundarschule');
    }

    public function content(): Content
    {
        if ($this->customText !== null) {
            $access = "Bitte setzen Sie über diesen Link Ihr Passwort:\n{$this->link}\n\n"
                ."Der Link gilt bis {$this->validUntil} und nur einmal. Beim ersten Anmelden richten Sie den zweiten Faktor mit einer Authenticator-App ein. "
                .'Danach finden Sie nach jeder Anmeldung die Übersicht Ihrer Aufträge. Bitte leiten Sie diese E-Mail nicht weiter; das Konto ist nur für Sie.'
                ."\n\nHaben Sie kein Konto erwartet? Dann ignorieren Sie diese E-Mail und melden Sie sich bei: ".(string) config('registry.contact.office');

            return new Content(text: 'mail.custom-text', with: ['body' => InvitationText::render($this->customText, $this->values(), $access)]);
        }

        return new Content(text: $this->municipality !== null ? 'mail.account-invitation-primary' : 'mail.account-invitation', with: [
            'school' => RegistrySettings::school()['name'],
            'contact' => (string) config('registry.contact.office'),
        ]);
    }

    /** @return array<string, string> */
    private function values(): array
    {
        return [
            'name' => $this->accountName,
            'gemeinde' => (string) $this->municipality,
            'schule' => RegistrySettings::school()['name'],
            'einschulung' => (string) $this->roundName,
            'frist' => (string) $this->dueOn,
            'kontakt' => (string) config('registry.contact.office'),
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
