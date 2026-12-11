<?php

namespace App\Mail;

use App\Support\RegistrySettings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Einladung zum Anhörungstermin (#203, U45, Datenschutz-Auflage 638) an Schulleitung und Lehrperson der
 * Sekundarschule: reine Text-Mail ohne Link; neutraler Betreff «Gesprächstermin Übertritt» ohne Namen; Kind nur als
 * «Vorname N.», dazu Klasse, Schule, Termin, Ort und Teilnehmende. Weder die Behörde noch das Verfahren werden genannt
 * (keine Wörter «Schulpflege» oder «Rekurs»), keine Abteilung, Elternerklärung oder Elternnamen. Versand über den
 * Auftrag App\Jobs\SendBoardHearingInvitation, der vorher den Zustand prüft. Kein Versand an die Eltern.
 */
final class BoardHearingInvitationMail extends Mailable
{
    use Queueable;
    use RoutedMail;

    public const SUBJECT = 'Gesprächstermin Übertritt';

    /**
     * @param  list<string>  $participants  Schulleitung und Lehrperson Sek mit Funktion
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

    /** Kind nur als «Vorname N.» (Initiale des Nachnamens). */
    public static function childLabel(string $givenName, string $familyName): string
    {
        return trim($givenName).' '.mb_substr(trim($familyName), 0, 1).'.';
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::SUBJECT);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.board-hearing-invitation', with: [
            'school' => RegistrySettings::school()['name'],
            'contact' => (string) config('registry.contact.office'),
        ]);
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Notices;
    }
}
