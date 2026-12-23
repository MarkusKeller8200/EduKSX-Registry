<?php

namespace App\Mail;

use App\Mail\Templates\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/** Wochenmeldung an die Schulleitung: neu gesperrte Konten und solche, deren Löschung zu prüfen ist (#432 O2, R12). Nur Zahlen. */
final class DueAccountsMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    public function __construct(public readonly int $locked, public readonly int $due, public readonly int $overdue = 0) {}

    protected function template(): array
    {
        return ['konten-faellig', 'standard'];
    }

    protected function templateValues(): array
    {
        return ['neu_gesperrt' => (string) $this->locked, 'zu_pruefen' => (string) $this->due, 'ueberfaellig' => (string) $this->overdue];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
