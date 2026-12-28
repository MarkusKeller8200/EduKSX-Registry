<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use App\Support\RegistrySettings;
use Illuminate\Mail\Mailable;

/**
 * Code zum Einlösen bei EduKSX-Ident an eine vorgeschlagene Lehrperson (#510 Paket 6e): wer sie vorgeschlagen hat, wozu, wo es Auskunft gibt
 * und bis wann der Code gilt. Ohne Kindernamen.
 */
final class TeacherCodeMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly string $teacherName,
        public readonly string $className,
        public readonly string $schoolName,
        public readonly string $municipalityName,
        public readonly string $link,
        public readonly string $validUntil,
    ) {}

    protected function template(): array
    {
        return ['zugang-klp-ident', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return [
            'name' => $this->teacherName,
            'klasse' => $this->className,
            'schulhaus' => $this->schoolName,
            'gemeinde' => $this->municipalityName,
            'gueltig_bis' => $this->validUntil,
            // fest, auch in einer geänderten Vorlage: wer vorgeschlagen hat, Frist und Auskunft (Auflage 2128)
            'zugang' => "{$this->link}\n\nVorgeschlagen hat Sie die Leitung der Schulverwaltung von {$this->municipalityName}. Bitte melden Sie sich dort mit Ihrem eigenen Konto an. Der Link gilt bis {$this->validUntil} und nur einmal. Bitte leiten Sie ihn nicht weiter. Fragen, auch dazu, was über Sie gespeichert ist: ".RegistrySettings::contact(),
        ];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Invitations;
    }
}
