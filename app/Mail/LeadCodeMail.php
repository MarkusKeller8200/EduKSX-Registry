<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use App\Support\RegistrySettings;
use Illuminate\Mail\Mailable;

/**
 * Einladung der Leitung einer abgebenden Schulgemeinde mit dem Code zum Einlösen bei EduKSX-Ident (#510 Paket 6h, UT6). Absenderin ist die
 * aufnehmende Schule; ohne Namen, weil sie nur die Adresse kennt.
 */
final class LeadCodeMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly string $municipalityName,
        public readonly string $roundName,
        public readonly string $link,
        public readonly string $validUntil,
    ) {}

    protected function template(): array
    {
        return ['zugang-leitung-ident', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return [
            'gemeinde' => $this->municipalityName,
            'einschulung' => $this->roundName,
            'gueltig_bis' => $this->validUntil,
            // fest, auch in einer geänderten Vorlage: Frist, Vergleich, bisheriges Konto und Auskunft (Auflagen 1545, 2141)
            'zugang' => "{$this->link}\n\nBitte melden Sie sich dort mit Ihrem eigenen Konto an. Der Link gilt bis {$this->validUntil} und nur einmal. Bitte leiten Sie ihn nicht weiter. EduKSX-Ident zeigt Ihnen danach ein Kennzeichen: Die Schule ruft Sie an und lässt es sich vorlesen. Per E-Mail fragt sie nie danach.\n\nVerlässt eine Lehrperson mit Aufgaben im Übertritt Ihre Schulgemeinde, melden Sie das bitte spätestens an ihrem letzten Arbeitstag in der Registry unter «Klassen». Verlassen Sie selbst die Schulgemeinde, meldet es eine zweite Stelle Ihrer Schulgemeinde der Sekundarschule.\n\nHaben Sie schon ein Konto in der Registry, sperrt es die Schule mit der Bestätigung; es wird später gelöscht. Fragen, auch dazu, was über Sie gespeichert ist: ".RegistrySettings::contact(),
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Invitations;
    }
}
