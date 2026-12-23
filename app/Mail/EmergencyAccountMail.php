<?php

namespace App\Mail;

use App\Access\EmergencyAccounts;
use App\Mail\Templates\TemplatedMail;
use App\Support\Organization;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Meldung zu einem Notfallkonto an die Funktionsadressen des Betriebs (#432 R21, KONZEPT-ANMELDUNG NK5): nur Ereignis,
 * Zeitpunkt, Instanz und Nummer; ohne Link, Name und Geräteadresse. Der Text ist fest.
 */
final class EmergencyAccountMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    public const TEMPLATE = 'notfallkonto';

    public function __construct(public readonly string $event, public readonly int $number, public readonly string $at) {}

    /** Zustellung nach allen Versuchen gescheitert: im Sicherheitsprotokoll sichtbar (NK5). */
    public function failed(Throwable $e): void
    {
        EmergencyAccounts::noticeFailed($this->number, $this->event, Organization::id());
    }

    protected function template(): array
    {
        return [self::TEMPLATE, in_array($this->event, EmergencyAccounts::EVENTS, true) ? $this->event : 'login'];
    }

    protected function templateValues(): array
    {
        return [
            'nummer' => (string) $this->number,
            'zeitpunkt' => Carbon::parse($this->at)->setTimezone('Europe/Zurich')->format('d.m.Y, H:i').' Uhr',
            'instanz' => (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: config('app.name')),
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
