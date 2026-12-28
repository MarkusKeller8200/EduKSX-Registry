<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;

/**
 * Einladung zum Gespräch über den Übertritt (#226 E3, Auflagen 740, 747): Mail an eine bestätigte Adresse,
 * je Person eine eigene Mail. Nur Anrede mit dem Vornamen, Termin (Datum und Zeit, kein Ort) bzw. «Bitte wählen Sie
 * online einen Termin» (nur mit freien Zeitfenstern, sonst «Die Klassenlehrperson teilt Ihnen den Termin mit»), Link zum Elternzugang und Hinweis auf den Code vom Brief. Kein Name des Kindes, keine Klasse,
 * keine Abteilung, kein Code, kein Ortsname. Betreff und Einleitung kann die KLP unter «Elterninfo» frei formulieren
 * (#291 L5, Auflage 1120); der übrige Rahmen bleibt fest. Erzeugt nur durch App\Jobs\SendParentMail.
 */
final class ParentInvitationMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public const SUBJECT = 'Einladung zum Gespräch Übertritt';

    /** Einleitung ohne eigenen Text der KLP */
    public const INTRO = 'Wir laden Sie zum Gespräch über den Übertritt in die Sekundarstufe ein.';

    /** Einleitung ohne Brief: nennt den Zweck nicht (#745) */
    public const NEUTRAL_INTRO = 'Wir laden Sie zum nächsten Gespräch mit der Klassenlehrperson ein.';

    public function __construct(
        public readonly ?string $firstName,
        public readonly string $link,
        public readonly string $validUntil,
        public readonly ?string $appointment,
        public readonly bool $changed,
        public readonly bool $canChoose = true,
        /** @var array{subject: string|null, intro: string|null} Betreff und Einleitung der KLP (#291 L5); null = Vorgabe */
        public readonly array $texts = ['subject' => null, 'intro' => null],
        /** Hinweis «provisorische Zuteilung im Elternzugang» (#294, nur mit Freigabe; nie die Zuteilung selbst) */
        public readonly bool $provisional = false,
        /** Anmeldung ohne Brief (#745) */
        public readonly bool $withoutLetter = false,
    ) {}

    protected function template(): array
    {
        return ['eltern-einladung', $this->withoutLetter ? MailTemplateCatalog::WITHOUT_LETTER : MailTemplateCatalog::STANDARD];
    }

    /**
     * Betreff der KLP (#291 L5) statt des Betreffs der Vorlage; der Text bleibt aus der Vorlage.
     *
     * @return array{subject: string|null, body: string|null}|null
     */
    protected function customTexts(): ?array
    {
        $subject = trim((string) $this->texts['subject']);

        return $subject !== '' ? ['subject' => $subject, 'body' => null] : null;
    }

    protected function templateValues(): array
    {
        $intro = trim((string) $this->texts['intro']);

        return [
            'anrede' => ParentAccessMail::greeting($this->firstName),
            'hinweis_aenderung' => $this->changed ? "Der Termin hat sich geändert.\n\n" : '',
            'einladungstext' => $intro !== '' ? $intro : ($this->withoutLetter ? self::NEUTRAL_INTRO : self::INTRO),
            'termin_hinweis' => match (true) {
                $this->appointment !== null && $this->appointment !== '' => 'Termin: '.$this->appointment,
                $this->canChoose => 'Bitte wählen Sie online einen Termin.',
                default => 'Die Klassenlehrperson teilt Ihnen den Termin mit.',
            },
            'link' => $this->link,
            'hinweis_provisorisch' => $this->provisional
                ? "\n\nIm Elternzugang sehen Sie zudem die provisorische Zuteilung der Klassenlehrperson. Massgebend ist der Zuteilungsentscheid nach dem Gespräch."
                : '',
            'gueltig_bis' => $this->validUntil,
            'schutzhinweis' => ParentAccessMail::accessNotice($this->validUntil, $this->withoutLetter),
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::ParentAccess;
    }
}
