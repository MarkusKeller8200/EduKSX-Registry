<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\MailTemplates;
use App\Mail\Templates\TemplatedMail;
use App\Transition\Parents\Slots\AppointmentIcs;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;

/**
 * Bestätigung einer Buchung bzw. Absage eines Gesprächsfensters (#227 E4, Auflagen 740, 748): Mail an eine
 * bestätigte Adresse, je Person eine eigene Mail. Nur Anrede mit dem Vornamen und Termin (Datum und Zeit, kein Ort);
 * kein Link, kein Name des Kindes, keine Klasse, kein Code, kein Ortsname. Erzeugt nur durch App\Jobs\SendParentMail.
 */
final class ParentBookingMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail {
        rendered as private renderedTemplate;
    }

    /** Absatz nach dem Termin (RO21 c): nennt weder, wer verzichtet, noch wer gebucht hat */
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

    /**
     * Hinweis auf den aufgehobenen Verzicht als eigener Absatz nach dem Termin, auch in angepassten Vorlagen; nie im Betreff.
     *
     * @return array{subject: string, body: string, source: string, values: array<string, string>}
     */
    protected function rendered(): array
    {
        $mail = $this->renderedTemplate();
        if (! $this->waiverLifted || $this->cancelled) {
            return $mail;
        }
        $blocks = explode("\n\n", $mail['source']);
        $position = count($blocks) - 1;
        foreach ($blocks as $index => $block) {
            if (str_contains($block, '{termin}')) {
                $position = $index + 1;
                break;
            }
        }
        array_splice($blocks, $position, 0, [self::WAIVER_LIFTED]);
        $mail['source'] = implode("\n\n", $blocks);

        return ['body' => MailTemplates::text($mail['source'], $mail['values'])] + $mail;
    }

    protected function template(): array
    {
        return ['eltern-buchung', ($this->cancelled ? 'cancelled' : 'booked').($this->withoutLetter ? '_'.MailTemplateCatalog::WITHOUT_LETTER : '')];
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
