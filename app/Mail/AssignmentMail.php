<?php

namespace App\Mail;

use App\Mail\Templates\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/**
 * Mitteilung zu einer Funktion mit erweiterten Rechten (#322 M19, Auflagen 84, 928, 1328) an die Person und die
 * Schulleitung Sek: beantragt, erhalten, abgelehnt oder entzogen. Nennt Konto, Funktion und Geschäftsnummer, keine Daten
 * von Kindern. Vor dem Umschalten sagt sie, dass die Funktion noch nicht wirkt.
 */
final class AssignmentMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    /** @param  'requested'|'granted'|'rejected'|'revoked'  $kind */
    public function __construct(
        public readonly string $kind,
        public readonly string $accountName,
        public readonly string $function,
        public readonly string $basis,
        public readonly bool $effective,
    ) {}

    protected function template(): array
    {
        return ['funktion-zuweisung', $this->kind];
    }

    protected function templateValues(): array
    {
        return [
            'name' => $this->accountName,
            'funktion' => $this->function,
            'auftrag_hinweis' => $this->basis !== '' ? ' (Geschäft '.$this->basis.')' : '',
            'wirkung' => $this->effective ? 'Sie gilt ab sofort.' : 'Sie gilt erst, wenn die Registry auf die neuen Funktionen umgestellt ist. Bis dahin gelten die bisherigen Rollen.',
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
