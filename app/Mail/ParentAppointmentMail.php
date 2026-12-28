<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use App\Transition\Parents\Slots\AppointmentIcs;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;

/**
 * Terminbestätigung mit Kalenderdatei (#292, Paket L6, Entscheid F5, Auflagen 1130, 1131): Mail an eine
 * bestätigte Adresse, je Person eine eigene Mail. Anrede mit dem Vornamen, Termin (Datum, Zeit, Ort) und die ICS-Datei
 * (App\Transition\Parents\Slots\AppointmentIcs); kein Link, kein Name des Kindes, keine Klasse, kein Code. Erzeugt nur
 * durch App\Jobs\SendParentMail.
 */
final class ParentAppointmentMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public const SUBJECT = 'Bestätigung Gesprächstermin Übertritt';

    public function __construct(
        public readonly ?string $firstName,
        public readonly string $appointment,
        #[\SensitiveParameter]
        public readonly string $ics,
        /** Anmeldung ohne Brief (#745): Mail und Kalenderdatei ohne den Zweck */
        public readonly bool $withoutLetter = false,
    ) {}

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn (): string => $this->ics, $this->withoutLetter ? AppointmentIcs::NEUTRAL_FILENAME : AppointmentIcs::FILENAME)
                ->withMime('text/calendar; charset=utf-8; method=PUBLISH'),
        ];
    }

    protected function template(): array
    {
        return ['eltern-termin', $this->withoutLetter ? MailTemplateCatalog::WITHOUT_LETTER : MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return ['anrede' => ParentAccessMail::greeting($this->firstName), 'termin' => $this->appointment];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::ParentAccess;
    }
}
