<?php

namespace App\Mail;

use App\Access\RoleRequests;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/**
 * Mitteilung zu einer Rolle mit erweiterten Rechten (U32, Auflagen 84, 85) an die Zielperson und die Schulleitung Sek:
 * beantragt, bestätigt oder abgelehnt; an die Schulleitung zudem, wenn eine sensible Rolle entzogen wurde. Zusatzrolle
 * «Auskunft» (#261): beantragt, zugewiesen (auch nach bestätigtem Antrag), abgelehnt oder entzogen an Person und
 * Schulleitung. Nennt Konto, Rolle und Auftragsreferenz, keine Daten von Kindern. Die Frist für die Bestätigung kommt aus der Konfiguration.
 */
final class RoleRequestMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    public const SUBJECTS = [
        'requested' => 'Rolle beantragt',
        'approved' => 'Rolle bestätigt',
        'rejected' => 'Antrag auf Rolle abgelehnt',
        'revoked' => 'Rolle entzogen',
        // Zusatzrolle «Auskunft» (#261, Auflage 928): zugewiesen per Befehl, entzogen in der Oberfläche oder per Befehl
        'granted' => 'Zusatzrolle zugewiesen',
        'withdrawn' => 'Zusatzrolle entzogen',
    ];

    /** Antrag auf die Zusatzrolle «Auskunft» (#261): eigener Betreff, Bestätigung nur durch die Schulleitung. */
    private const ADDITIONAL_SUBJECTS = [
        'requested' => 'Zusatzrolle beantragt',
        'rejected' => 'Antrag auf Zusatzrolle abgelehnt',
    ];

    public function __construct(
        public readonly string $kind,
        public readonly string $accountName,
        public readonly string $roleLabel,
        public readonly string $mandateReference,
        public readonly bool $additionalRole = false,
    ) {}

    protected function template(): array
    {
        $variant = $this->additionalRole && array_key_exists($this->kind, self::ADDITIONAL_SUBJECTS) ? $this->kind.'_additional' : $this->kind;

        return ['rollenantrag', array_key_exists($this->kind, self::SUBJECTS) ? $variant : 'rejected'];
    }

    protected function templateValues(): array
    {
        return [
            'name' => $this->accountName,
            'rolle' => $this->roleLabel,
            'auftrag' => $this->mandateReference,
            'auftrag_hinweis' => $this->mandateReference !== '' ? ' (Auftrag '.$this->mandateReference.')' : '',
            'tage' => (string) RoleRequests::validDays(),
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
