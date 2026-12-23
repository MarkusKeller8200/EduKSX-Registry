<?php

namespace App\Mail;

use App\Access\RoleRequests;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/**
 * Mitteilung an die Funktionsadresse der Schulleitung zur Löschung eines gesperrten Kontos (#436): beantragt,
 * ausgeführt oder abgelehnt. Nennt Name, Rolle und Geschäftsnummer, im Betreff keinen Namen; ohne Links.
 */
final class AccountDeletionMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    /** @param  'requested'|'requested_learner'|'deleted'|'deleted_learner'|'deleted_last_org_admin'|'rejected'|'returned'  $kind */
    public function __construct(
        public readonly string $kind,
        public readonly string $accountName,
        public readonly string $roleLabel,
        public readonly string $reference,
    ) {}

    protected function template(): array
    {
        return ['konto-loeschung', $this->kind];
    }

    protected function templateValues(): array
    {
        return [
            'name' => $this->accountName,
            'rolle' => $this->roleLabel,
            'auftrag' => $this->reference,
            'tage' => (string) RoleRequests::validDays(),
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
