<?php

namespace App\Mail;

use App\Access\RoleRequests;
use App\Support\RegistrySettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Mitteilung zu einer Rolle mit erweiterten Rechten (U32, Auflagen 84, 85) an die Zielperson und die Schulleitung Sek:
 * beantragt, bestätigt oder abgelehnt; an die Schulleitung zudem, wenn eine sensible Rolle entzogen wurde. Zusatzrolle
 * «Auskunft» (#261): zugewiesen oder entzogen an Person und Schulleitung. Nennt Konto,
 * Rolle und Auftragsreferenz, keine Daten von Kindern. Die Frist für die Bestätigung kommt aus der Konfiguration.
 */
final class RoleRequestMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use RoutedMail;

    public const SUBJECTS = [
        'requested' => 'Rolle beantragt',
        'approved' => 'Rolle bestätigt',
        'rejected' => 'Antrag auf Rolle abgelehnt',
        'revoked' => 'Rolle entzogen',
        // Zusatzrolle «Auskunft» (#261, Auflage 928): zugewiesen per Befehl, entzogen in der Oberfläche oder per Befehl
        'granted' => 'Zusatzrolle zugewiesen',
        'withdrawn' => 'Zusatzrolle entzogen',
    ];

    public function __construct(
        public readonly string $kind,
        public readonly string $accountName,
        public readonly string $roleLabel,
        public readonly string $mandateReference,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (self::SUBJECTS[$this->kind] ?? 'Rolle').': '.$this->roleLabel);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.role-request', with: [
            'school' => RegistrySettings::school()['name'],
            'days' => RoleRequests::validDays(),
        ]);
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
