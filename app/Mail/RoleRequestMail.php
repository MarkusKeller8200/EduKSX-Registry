<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Mitteilung zu einer sensiblen Rolle (U32, Auflage 84) an die Zielperson und die Schulleitung Sek: beantragt,
 * bestätigt oder abgelehnt. Nennt Konto, Rolle und Auftragsreferenz, keine Daten von Kindern.
 */
final class RoleRequestMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public const SUBJECTS = [
        'requested' => 'Sensible Rolle beantragt',
        'approved' => 'Sensible Rolle bestätigt',
        'rejected' => 'Antrag auf sensible Rolle abgelehnt',
    ];

    public function __construct(
        public readonly string $kind,
        public readonly string $accountName,
        public readonly string $roleLabel,
        public readonly string $mandateReference,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (self::SUBJECTS[$this->kind] ?? 'Sensible Rolle').': '.$this->roleLabel);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.role-request', with: [
            'school' => (string) config('registry.contact.school'),
        ]);
    }
}
