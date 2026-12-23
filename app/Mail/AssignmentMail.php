<?php

namespace App\Mail;

use App\Access\RoleModel;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/**
 * Mitteilung zu einer Funktion mit erweiterten Rechten (#322 M19, Auflagen 84, 928, 1328) an die Person und die
 * Schulleitung Sek: beantragt, erhalten, abgelehnt oder entzogen. Nennt Konto, Funktion und Geschäftsnummer, keine Daten
 * von Kindern. Vor dem Umschalten sagt sie, dass die Funktion noch nicht wirkt.
 */
final class AssignmentMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    /**
     * @param  'requested'|'granted'|'rejected'|'revoked'  $kind
     * @param  string|null  $validFrom  Beginn (TT.MM.JJJJ), leer = ab sofort, null = erst nach dem Umschalten
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $accountName,
        public readonly string $function,
        public readonly string $basis,
        public readonly ?string $validFrom,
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
            'wirkung' => match ($this->validFrom) {
                null => 'Sie gilt erst, wenn die Registry auf die neuen Funktionen umgestellt ist. Bis dahin gelten die bisherigen Rollen.',
                '' => 'Sie gilt ab sofort.',
                default => 'Sie gilt ab dem '.$this->validFrom.'.',
            }.($this->validFrom !== null && ! RoleModel::active() ? ' In der übrigen Registry gelten bis zur Umstellung die bisherigen Rollen; nur Zuweisungen, Freigaben und der Halt im Sicherheitsprotokoll richten sich schon danach.' : ''),
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
