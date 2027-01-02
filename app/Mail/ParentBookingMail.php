<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use App\Transition\Parents\Slots\AppointmentIcs;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Bestätigung einer Buchung bzw. Absage eines Gesprächsfensters (#227 E4, Auflagen 740, 748): Mail an eine
 * bestätigte Adresse, je Person eine eigene Mail. Nur Anrede mit dem Vornamen und Termin (Datum und Zeit, kein Ort);
 * kein Link, kein Name des Kindes, keine Klasse, kein Code, kein Ortsname. Erzeugt nur durch App\Jobs\SendParentMail.
 */
final class ParentBookingMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    /** Zeile nach dem Termin (RO21 c): nennt weder, wer verzichtet, noch wer gebucht hat */
    public const WAIVER_LIFTED = 'Ein früherer Verzicht auf diesen Termin gilt damit nicht mehr.';

    public const SUBJECT = 'Gesprächstermin Übertritt';

    public function __construct(
        public readonly ?string $firstName,
        public readonly ?string $appointment,
        public readonly bool $cancelled,
        public readonly int $changeHours,
        #[\SensitiveParameter]
        public readonly ?string $ics = null,
        /** Anmeldung ohne Brief (#745): Mail und Kalenderdatei ohne den Zweck */
        public readonly bool $withoutLetter = false,
        public readonly bool $waiverLifted = false,
    ) {}

    /** @return list<Attachment> Kalenderdatei zur Buchung (#723), ohne Ort wie die Mail selbst */
    public function attachments(): array
    {
        $ics = $this->ics;

        return $ics === null ? [] : [
            Attachment::fromData(fn (): string => $ics, $this->withoutLetter ? AppointmentIcs::NEUTRAL_FILENAME : AppointmentIcs::FILENAME)
                ->withMime('text/calendar; charset=utf-8; method=PUBLISH'),
        ];
    }

    /** Der Hinweis auf den Verzicht steht nie im Betreff, auch wenn eine angepasste Vorlage dort den Termin nennt. */
    public function envelope(): Envelope
    {
        return new Envelope(subject: trim(str_replace(self::WAIVER_LIFTED, '', $this->rendered()['subject'])));
    }

    protected function template(): array
    {
        return ['eltern-buchung', ($this->cancelled ? 'cancelled' : 'booked').($this->withoutLetter ? '_'.MailTemplateCatalog::WITHOUT_LETTER : '')];
    }

    protected function templateValues(): array
    {
        return [
            'anrede' => ParentAccessMail::greeting($this->firstName),
            // am Termin statt als eigener Platzhalter: erscheint auch in angepassten Vorlagen
            'termin' => $this->appointment.($this->waiverLifted && ! $this->cancelled ? "\n".self::WAIVER_LIFTED : ''),
            'aenderbar_stunden' => (string) $this->changeHours,
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::ParentAccess;
    }
}
