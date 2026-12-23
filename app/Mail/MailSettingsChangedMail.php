<?php

namespace App\Mail;

use App\Access\MailSettingsNotice;
use App\Access\RoleModel;
use App\Access\RoleRequests;
use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Mitteilung an die Funktionsadresse der Schulleitung, wenn die Technik etwas am E-Mail-Versand ändert (#322, Auflage 1330):
 * Verbindung, Absender, Versandweg, Vorlagen, Signatur, erlaubte Domains oder diese Adresse selbst. Ohne Werte, Namen und Links;
 * der Text ist fest, damit ihn niemand vorher ändert.
 */
final class MailSettingsChangedMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    public const TEMPLATE = 'mailversand-geaendert';

    /**
     * Nur im neuen Rollenmodell: Bis dahin ändert die Administration, die auch das Fachliche verantwortet. Ein Fehler beim Einreihen
     * hält die gespeicherte Änderung nicht auf; sie steht im Sicherheitsprotokoll.
     *
     * @param  string|null  $previous  bisherige Adresse, wenn sie sich ändert: Die Mitteilung geht an beide
     */
    public static function notify(?string $previous = null): void
    {
        try {
            if (! RoleModel::active()) {
                return;
            }
            MailSettingsNotice::mark();
            $addresses = array_values(array_unique(array_filter([$previous, RoleRequests::schoolHeadAddress()])));
            if ($addresses === []) {
                Log::warning('registry.mail_settings_changed.no_recipient');
            }
            foreach ($addresses as $address) {
                Mail::to($address)->queue(new self);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    protected function template(): array
    {
        return [self::TEMPLATE, MailTemplateCatalog::STANDARD];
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
