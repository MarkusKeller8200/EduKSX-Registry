<?php

namespace App\Mail;

use App\Mail\Templates\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

/**
 * Mitteilung zum zweiten Übertrittsgespräch (#114, Datenschutz-Auflage 263) an die Lehrperson der Sekundarschule und
 * die Primar-Klassenlehrpersonen: Mail ohne Link; Betreff ohne Namen; Kind nur als «Vorname N.», dazu Klasse,
 * Schule, Termin, Ort und Lehrperson Sek. Kein «ZE2», keine Abteilung, Elternerklärung, Bemerkung oder Elternnamen.
 * Ohne Termin (#215, U51) heisst es «vorgesehen»; für das Vorgespräch nennt die Mail den Kontakt der jeweils anderen
 * Lehrperson (Name und dienstliche Adresse aus erlaubter Domain, Auflage 678); den Termin legt die Klassenlehrperson fest.
 * Die Schulleitung des Primarschulhauses (#703, Auflage 1917) erhält einen eigenen Text: nur Kind, Klasse, Schule, Termin,
 * Ort und Lehrperson Sek, ohne Kontaktadressen und ohne Handlungsanweisung.
 * Versand über die Warteschlange mit dem Auftrag App\Jobs\SendSecondTalkNotice, der vorher den Zustand prüft
 * (Auflage 262); die Mail selbst wird dort direkt gesendet.
 */
final class SecondTalkNoticeMail extends Mailable
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    public const FOR_SECONDARY = 'secondary';

    public const FOR_CLASS_TEACHER = 'class_teacher';

    public const FOR_PRIMARY_HEAD = 'primary_head';

    /** Ort, solange keiner erfasst ist */
    public const PLACE_OPEN = 'wird noch mitgeteilt';

    /**
     * @param  string|null  $scheduledLabel  null = Termin noch offen (legt die Klassenlehrperson fest)
     * @param  list<string>  $contacts  Kontakt für das Vorgespräch («Name, Adresse»)
     */
    public function __construct(
        public readonly string $childLabel,
        public readonly string $className,
        public readonly string $schoolName,
        public readonly ?string $scheduledLabel,
        public readonly string $place,
        public readonly string $secondaryTeacher,
        public readonly bool $changed = false,
        public readonly string $audience = self::FOR_CLASS_TEACHER,
        public readonly array $contacts = [],
        public readonly bool $byTeacher = false,
    ) {}

    protected function template(): array
    {
        return ['zweites-gespraech', $this->audience];
    }

    protected function templateValues(): array
    {
        $contacts = '';
        if ($this->contacts !== []) {
            $contacts = ($this->audience === self::FOR_SECONDARY ? 'Klassenlehrperson für das Vorgespräch:' : 'Kontakt der Lehrperson Sekundarschule für das Vorgespräch:')
                ."\n".implode("\n", array_map(fn (string $line): string => '- '.$line, $this->contacts))."\n\n";
        }

        return [
            'kind' => $this->childLabel,
            'klasse' => $this->className,
            'schulhaus' => $this->schoolName,
            'termin_zeilen' => self::appointmentLines($this->scheduledLabel, $this->place),
            'lehrperson_sek' => $this->secondaryTeacher,
            'kontakte_vorgespraech' => $contacts,
        ] + self::phrases($this->audience, $this->scheduledLabel === null, $this->changed, $this->byTeacher);
    }

    public static function appointmentLines(?string $scheduledLabel, string $place): string
    {
        return $scheduledLabel === null ? 'Termin: wird von der Klassenlehrperson festgelegt' : "Termin: {$scheduledLabel}\nOrt: {$place}";
    }

    /**
     * Sätze je Empfängerkreis und Stand; auch für die Vorschau (#837).
     *
     * @return array{einleitung: string, naechster_schritt: string}
     */
    public static function phrases(string $audience, bool $open, bool $changed, bool $byTeacher): array
    {
        $secondary = $audience === self::FOR_SECONDARY;
        $primaryHead = $audience === self::FOR_PRIMARY_HEAD;
        $intro = match (true) {
            $primaryHead => 'Für ein Kind Ihres Schulhauses ist ein zweites Übertrittsgespräch vorgesehen. Aktueller Stand:',
            $changed => 'Die Angaben zum zweiten Übertrittsgespräch haben sich geändert. Aktuelle Angaben:',
            $open && $secondary => 'Sie sind als Lehrperson der Sekundarschule für ein zweites Übertrittsgespräch vorgesehen:',
            $open => 'Für das zweite Übertrittsgespräch ist folgende Lehrperson der Sekundarschule vorgesehen:',
            $byTeacher => 'Die Klassenlehrperson hat den Termin für das zweite Übertrittsgespräch festgelegt:',
            default => 'Für das zweite Übertrittsgespräch ist folgender Termin geplant:',
        };
        $next = match (true) {
            $primaryHead => 'Diese Mitteilung dient Ihrer Information. Sie ersetzt eine frühere Mitteilung zu diesem Gespräch.',
            ! $open => 'Die Klassenlehrperson lädt die Eltern ein.',
            $secondary => 'Die Klassenlehrperson nimmt für ein Vorgespräch mit Ihnen Kontakt auf. Dabei suchen Sie gemeinsam mögliche Termine; die Klassenlehrperson lädt die Eltern ein und trägt den Termin ein.',
            default => 'Bitte nehmen Sie für das Vorgespräch Kontakt auf, laden Sie die Eltern ein und tragen Sie den vereinbarten Termin auf der Seite des Kindes ein.',
        };

        return ['einleitung' => $intro, 'naechster_schritt' => $next."\n"];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Notices;
    }
}
