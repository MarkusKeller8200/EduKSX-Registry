<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;

/**
 * Mitteilung an die Funktionsadresse der Sek, dass eine Primarschulgemeinde ihre Liste geliefert hat (#111,
 * Auflage 254): nur Gemeinde, Einschulung, Datum und Anzahl Klassen und Kinder, keine Namen.
 */
final class DeliveryReceivedMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly string $municipality,
        public readonly string $roundName,
        public readonly string $deliveredOn,
        public readonly int $classes,
        public readonly int $students,
        public readonly string $link,
    ) {}

    protected function template(): array
    {
        return ['liste-geliefert', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return [
            'gemeinde' => $this->municipality,
            'einschulung' => $this->roundName,
            'geliefert_am' => $this->deliveredOn,
            'klassen' => (string) $this->classes,
            'kinder' => (string) $this->students,
            'link' => $this->link,
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Notices;
    }
}
