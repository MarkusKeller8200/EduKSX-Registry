<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

/**
 * Mitteilung über eine neue Anfrage für ein Zweitgespräch (#229, Auflage 719) an die zuständige Schulleitung bzw. die
 * Verwaltung Sek: reine Text-Mail ohne Personendaten (kein Kind, keine Klasse, keine Nachricht), mit Link auf die
 * Übersicht der Anfragen. Der Link führt auf eine Seite mit Anmeldung, er ist kein Zugangslink.
 */
final class SecondTalkRequestMail extends Mailable
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    public const SUBJECT = 'Neue Anfrage für ein Zweitgespräch';

    public function __construct(public readonly string $url) {}

    protected function template(): array
    {
        return ['anfrage-zweitgespraech', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return ['link' => $this->url];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Notices;
    }
}
