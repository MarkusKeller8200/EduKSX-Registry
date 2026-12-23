<?php

namespace App\Mail;

use App\Access\RoleModel;
use App\Access\RoleRequests;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;

/**
 * Mitteilung an die Funktionsadresse der Schulleitung, wenn die Technik den E-Mail-Versand ändert (#322, Auflage 1330):
 * Verbindung, Absender oder Versandweg. Ohne Werte, Namen und Links.
 */
final class MailSettingsChangedMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    /** Nur im neuen Rollenmodell: Bis dahin ändert die Administration, die auch das Fachliche verantwortet. */
    public static function notify(): void
    {
        $address = RoleModel::active() ? RoleRequests::schoolHeadAddress() : null;
        if ($address !== null) {
            Mail::to($address)->queue(new self);
        }
    }

    protected function template(): array
    {
        return ['mailversand-geaendert', 'standard'];
    }

    protected function templateValues(): array
    {
        return [];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
