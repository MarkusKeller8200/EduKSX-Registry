<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use App\Models\BoardHearing;
use App\Models\TransitionStudent;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

/**
 * Einladung zum Anhörungstermin (#203, U45, Datenschutz-Auflage 638) an die Schulleitung der Primarschule und
 * die Lehrperson der Sekundarschule: Mail ohne Link; neutraler Betreff «Gesprächstermin Übertritt» ohne Namen; Kind nur als
 * «Vorname N.», dazu Klasse, Schule, Termin, Ort und Teilnehmende. Weder die Behörde noch das Verfahren werden genannt
 * (keine Wörter «Schulpflege» oder «Rekurs»), keine Abteilung, Elternerklärung oder Elternnamen. Versand über den
 * Auftrag App\Jobs\SendBoardHearingInvitation, der vorher den Zustand prüft. Kein Versand an die Eltern.
 */
final class BoardHearingInvitationMail extends Mailable
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    public const SUBJECT = 'Gesprächstermin Übertritt';

    /**
     * @param  list<string>  $participants  Schulleitung Primar und Lehrperson Sek mit Funktion
     */
    public function __construct(
        public readonly string $childLabel,
        public readonly string $className,
        public readonly string $schoolName,
        public readonly string $scheduledLabel,
        public readonly string $place,
        public readonly array $participants,
        public readonly bool $changed = false,
    ) {}

    /** Die Einladung zu einem Termin: Versand und Vorschau nutzen denselben Text (#864). */
    public static function for(BoardHearing $hearing, TransitionStudent $student, bool $changed): self
    {
        $participants = [$hearing->school_head_name.' (Schulleitung Primarschule)'];
        if ($hearing->secondary_teacher_name !== null) {
            $participants[] = $hearing->secondary_teacher_name.' (Lehrperson Sekundarschule)';
        }
        $scheduled = $hearing->scheduled_at->copy();
        $scheduled->locale('de');

        return new self(
            self::childLabel($student->given_name, $student->family_name),
            $student->className(),
            $student->schoolName(),
            $scheduled->isoFormat('dddd, DD.MM.YYYY').', '.$scheduled->format('H:i').' Uhr',
            $hearing->place ?? 'wird noch mitgeteilt',
            $participants,
            $changed,
        );
    }

    /** @return array<string, string> Werte der Vorlage für die Vorschau vor dem Versand (#864) */
    public function previewValues(): array
    {
        return $this->templateValues();
    }

    /** Kind nur als «Vorname N.» (Initiale des Nachnamens). */
    public static function childLabel(string $givenName, string $familyName): string
    {
        return trim($givenName).' '.mb_substr(trim($familyName), 0, 1).'.';
    }

    protected function template(): array
    {
        return ['gespraechstermin', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return [
            'einleitung' => $this->changed
                ? 'Die Angaben zum Gesprächstermin haben sich geändert. Aktuelle Angaben:'
                : 'Sie sind zu folgendem Gespräch mit den Eltern zum Übertritt eingeladen:',
            'kind' => $this->childLabel,
            'klasse' => $this->className,
            'schulhaus' => $this->schoolName,
            'termin' => $this->scheduledLabel,
            'ort' => $this->place,
            'teilnehmende' => implode(', ', $this->participants),
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Notices;
    }
}
