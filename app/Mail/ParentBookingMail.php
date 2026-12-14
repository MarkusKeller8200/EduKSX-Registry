<?php

namespace App\Mail;

use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;

/**
 * Bestätigung einer Buchung bzw. Absage eines Gesprächsfensters (#227 E4, Auflagen 740, 748): reine Text-Mail an eine
 * bestätigte Adresse, je Person eine eigene Mail. Nur Anrede mit dem Vornamen und Termin (Datum und Zeit, kein Ort);
 * kein Link, kein Name des Kindes, keine Klasse, kein Code, kein Ortsname. Erzeugt nur durch App\Jobs\SendParentMail.
 */
final class ParentBookingMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public const SUBJECT = 'Gesprächstermin Übertritt';

    public function __construct(
        public readonly ?string $firstName,
        public readonly ?string $appointment,
        public readonly bool $cancelled,
        public readonly int $changeHours,
    ) {}

    protected function template(): array
    {
        return ['eltern-buchung', $this->cancelled ? 'cancelled' : 'booked'];
    }

    protected function templateValues(): array
    {
        return [
            'anrede' => ParentAccessMail::greeting($this->firstName),
            'termin' => (string) $this->appointment,
            'aenderbar_stunden' => (string) $this->changeHours,
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::ParentAccess;
    }
}
