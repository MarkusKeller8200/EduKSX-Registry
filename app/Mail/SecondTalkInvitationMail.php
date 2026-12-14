<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use App\Support\RegistrySettings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

/**
 * Einladung der Eltern zum Zweitgespräch per E-Mail (#230, Auflagen 724–727): nur mit eingeschalteter Elternmail
 * (`registry.parent_mail.enabled`, wie Z6, erst nach den Mail-Auflagen 286/287/558). Reine Text-Mail ohne Link, ohne
 * Namen des Kindes, ohne Abteilung oder Elternerklärung: nur Termin, Ort und Kontakt der Schule.
 */
final class SecondTalkInvitationMail extends Mailable
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    public const SUBJECT = 'Einladung zum Gespräch zum Übertritt';

    public function __construct(
        public readonly string $scheduledLabel,
        public readonly string $place,
    ) {}

    protected function template(): array
    {
        return ['zweitgespraech-eltern', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        $school = RegistrySettings::school();
        $contact = trim(implode(', ', array_filter([$school['office'], $school['phone'], $school['email']])));

        return [
            'termin' => $this->scheduledLabel,
            'ort' => $this->place,
            'kontakt_sek' => $contact !== '' ? "\n\nKontakt der Sekundarschule: ".$contact : '',
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Parents;
    }
}
